<?php

namespace App\Support;

use App\Models\AchatAction;
use App\Models\AuditLog;
use App\Models\EcritureCompteFinancier;
use App\Models\Radiation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Annuler un achat ou une radiation, et remettre le solde d'aplomb.
 *
 * L'opération n'est pas effacée : elle reçoit une date, un auteur et un motif,
 * et cesse de compter — voir le trait SAnnule. Reste l'argent, qui demande
 * plus de soin que les actions.
 *
 * Le solde d'un compte n'est pas une somme : chaque écriture porte le solde
 * qu'elle laisse derrière elle, et CompteInvestissement::solde() lit celui de
 * la dernière. Retirer une écriture du milieu fausserait donc toutes les
 * suivantes. On en écrit une de plus, qui compense — ce que fait déjà
 * l'ajustement, et qui a le mérite de laisser lire les deux mouvements.
 */
class Annulation
{
    /**
     * Annule un achat. Rend au solde l'argent qui en était sorti, si l'achat
     * avait été payé depuis le compte.
     */
    public static function achat(AchatAction $achat, string $motif, ?int $userId): void
    {
        // Le rachat par le Waqf suit sa radiation : l'annuler seul laisserait
        // des actions radiées que personne n'a reprises, contre la règle.
        if ($achat->estUnRachat()) {
            throw ValidationException::withMessages([
                'motif' => __("Ce rachat par le Waqf suit la radiation :numero : c'est elle qu'il faut annuler, et le rachat partira avec elle.", ['numero' => $achat->radiation?->numero_radiation]),
            ]);
        }

        self::verifier($achat, $motif);

        DB::transaction(function () use ($achat, $motif, $userId) {
            // L'écriture d'abord, tant que l'achat compte encore : elle lit le
            // solde courant, que l'annulation ne change pas, mais l'ordre rend
            // la lecture du journal plus naturelle.
            $sortie = EcritureCompteFinancier::where('reference_type', 'achats_actions')
                ->where('reference_id', $achat->id)
                ->where('type_ecriture', 'achat_action')
                ->first();

            // Un achat payé de l'extérieur n'a pas d'écriture : l'argent n'est
            // jamais passé par le compte, il n'y a rien à rendre.
            if ($sortie) {
                $achat->compte->ajouterEcriture(
                    type: 'ajustement',
                    montant: abs((float) $sortie->montant),
                    dateEcriture: now()->toDateString(),
                    referenceType: 'achats_actions',
                    referenceId: $achat->id,
                    observationCle: Observation::ANNULATION_ACHAT,
                    observationParametres: [
                        'numero' => $achat->numero_achat,
                        'actions' => $achat->nombre_actions,
                        'motif' => $motif,
                    ],
                    userId: $userId,
                );
            }

            $achat->forceFill(self::marque($motif, $userId))->save();

            AuditLog::enregistrer(
                action: 'annulation',
                entite: 'achat',
                entiteId: $achat->id,
                avant: [
                    'numero_achat' => $achat->numero_achat,
                    'nombre_actions' => (int) $achat->nombre_actions,
                    'montant' => (float) $achat->montant,
                    'solde_rendu' => $sortie ? abs((float) $sortie->montant) : 0,
                ],
                apres: ['annule_le' => $achat->annule_le?->toDateTimeString(), 'motif' => $motif],
            );
        });
    }

    /**
     * Annule une radiation. Reprend au solde le capital qu'elle y avait porté.
     */
    public static function radiation(Radiation $radiation, string $motif, ?int $userId): void
    {
        self::verifier($radiation, $motif);

        // Un capital déjà versé ne se reprend pas d'un trait de plume :
        // l'argent est sorti, et le compte n'a pas de quoi le rendre. Il faut
        // d'abord défaire le versement, ce qui est un acte distinct.
        $verse = EcritureCompteFinancier::where('reference_type', 'radiations')
            ->where('reference_id', $radiation->id)
            ->where('type_ecriture', 'paiement')
            ->sum(DB::raw('ABS(montant)'));

        if ((float) $verse > 0) {
            throw ValidationException::withMessages([
                'motif' => __("Cette radiation a déjà donné lieu à un versement de :montant CFA. Reprenez d'abord le versement ; l'annulation ne peut pas rendre un argent déjà sorti.", ['montant' => Montant::format((float) $verse)]),
            ]);
        }

        // Le rachat par le Waqf part avec la radiation. Il porte sur un mois
        // plus tardif, dans la catégorie waqf : s'il a déjà servi au dividende
        // du Waqf, la radiation ne peut plus être reprise non plus.
        $rachat = $radiation->rachat;

        if ($rachat && ($verrou = $rachat->raisonDuVerrou())) {
            throw ValidationException::withMessages([
                'motif' => __("Le rachat :numero par le Waqf ne peut plus être repris : :raison", ['numero' => $rachat->numero_achat, 'raison' => $verrou]),
            ]);
        }

        DB::transaction(function () use ($radiation, $motif, $userId, $rachat) {
            if ($rachat) {
                // En français, comme tout motif saisi : il est rangé en base,
                // pas traduit à l'affichage.
                $rachat->forceFill(self::marque(
                    'Radiation ' . $radiation->numero_radiation . ' annulée : ' . trim($motif),
                    $userId,
                ))->save();

                AuditLog::enregistrer(
                    action: 'annulation',
                    entite: 'achat',
                    entiteId: $rachat->id,
                    avant: ['numero_achat' => $rachat->numero_achat, 'nombre_actions' => (int) $rachat->nombre_actions],
                    apres: ['annule_le' => $rachat->annule_le?->toDateTimeString(), 'radiation' => $radiation->numero_radiation],
                );
            }

            $entree = EcritureCompteFinancier::where('reference_type', 'radiations')
                ->where('reference_id', $radiation->id)
                ->where('type_ecriture', 'radiation')
                ->first();

            if ($entree) {
                $radiation->compte->ajouterEcriture(
                    type: 'ajustement',
                    montant: -abs((float) $entree->montant),
                    dateEcriture: now()->toDateString(),
                    referenceType: 'radiations',
                    referenceId: $radiation->id,
                    observationCle: Observation::ANNULATION_RADIATION,
                    observationParametres: [
                        'numero' => $radiation->numero_radiation,
                        'actions' => $radiation->nombre_actions_radiees,
                        'motif' => $motif,
                    ],
                    userId: $userId,
                );
            }

            $radiation->forceFill(self::marque($motif, $userId))->save();

            AuditLog::enregistrer(
                action: 'annulation',
                entite: 'radiation',
                entiteId: $radiation->id,
                avant: [
                    'numero_radiation' => $radiation->numero_radiation,
                    'nombre_actions_radiees' => (int) $radiation->nombre_actions_radiees,
                    'montant_total' => (float) $radiation->montant_total,
                    'solde_repris' => $entree ? abs((float) $entree->montant) : 0,
                ],
                apres: ['annule_le' => $radiation->annule_le?->toDateTimeString(), 'motif' => $motif],
            );
        });
    }

    /** @return array<string, mixed> */
    private static function marque(string $motif, ?int $userId): array
    {
        return [
            'annule_le' => now(),
            'annule_par' => $userId,
            'motif_annulation' => trim($motif),
        ];
    }

    /**
     * Les deux conditions communes : le mois ne doit pas avoir été servi, et le
     * motif ne doit pas être vide. Un motif est ce qui distingue une annulation
     * d'un effacement.
     */
    private static function verifier(AchatAction|Radiation $operation, string $motif): void
    {
        if (mb_strlen(trim($motif)) < 5) {
            throw ValidationException::withMessages([
                'motif' => __("Dites pourquoi vous annulez : ce motif est ce que relira la personne qui retrouvera cette opération."),
            ]);
        }

        if ($verrou = $operation->raisonDuVerrou()) {
            throw ValidationException::withMessages(['motif' => $verrou]);
        }
    }
}
