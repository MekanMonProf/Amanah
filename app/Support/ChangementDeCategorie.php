<?php

namespace App\Support;

use App\Models\AchatAction;
use App\Models\AuditLog;
use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\EcritureCompteFinancier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Passer un achat saisi dans la mauvaise catégorie sur l'autre compte du même
 * investisseur : commercial vers waqf, ou l'inverse.
 *
 * C'est une erreur de saisie, pas une opération : l'investisseur a acheté ses
 * actions une fois, dans une catégorie, et l'écran en a choisi une autre.
 * Annuler puis ressaisir dirait la même chose en deux lignes et un numéro de
 * plus ; déplacer garde le numéro, la date, les reçus et l'attestation, et
 * laisse au journal d'audit la trace du changement.
 *
 * Les conditions sont celles de l'annulation, et pour la même raison : le
 * calcul des dividendes rejoue l'historique de chaque compte. Tant qu'aucun
 * barème n'a été fixé pour le mois de l'achat — dans l'une ou l'autre des deux
 * catégories —, aucun dividende n'a été calculé dessus, et le déplacer ne
 * fausse rien.
 */
class ChangementDeCategorie
{
    public const CATEGORIES = ['commercial', 'waqf'];

    /** La catégorie vers laquelle cet achat irait. */
    public static function cible(AchatAction $achat): string
    {
        return $achat->compte->categorie === 'waqf' ? 'commercial' : 'waqf';
    }

    /**
     * Pourquoi l'achat ne peut pas changer de catégorie, en une phrase pour
     * l'écran. Null quand il le peut.
     */
    public static function raisonDuRefus(AchatAction $achat): ?string
    {
        if ($achat->estAnnulee()) {
            return __("Cet achat est annulé : il ne compte plus, il n'y a rien à déplacer.");
        }

        // Un présent est versé au Waqf caritatif par nature : sa catégorie
        // n'est pas un choix de saisie.
        if ($achat->estUnPresent()) {
            return __("Un présent est toujours versé au compte waqf du Waqf caritatif : sa catégorie ne se change pas.");
        }

        // Le rachat d'une radiation va au compte waqf du Waqf par règle.
        if ($achat->estUnRachat()) {
            return __("Un rachat de radiation est toujours porté au compte waqf du Waqf Dolel Xamxam : sa catégorie ne se change pas.");
        }

        // Un réinvestissement est payé par les dividendes de son propre compte :
        // le déplacer couperait les actions de l'argent qui les a achetées.
        if ($achat->type_achat === 'benefice') {
            return __("Un réinvestissement est payé par les dividendes de son compte : il reste dans sa catégorie.");
        }

        // Un achat payé depuis le solde a fait sortir de l'argent de ce compte.
        // Le déplacer seul laisserait cet argent sorti d'un compte pour des
        // actions logées dans l'autre.
        if (self::payeDepuisLeSolde($achat)) {
            return __("Cet achat a été payé depuis le solde du compte : annulez-le pour rendre l'argent, puis ressaisissez-le dans la bonne catégorie.");
        }

        $servie = BaremeDividende::whereIn('categorie', self::CATEGORIES)
            ->whereDate('periode', '>=', $achat->moisConcerne()->toDateString())
            ->orderBy('periode')
            ->value('periode');

        if ($servie !== null) {
            return __("Le dividende de :periode a déjà été distribué. Changer la catégorie de cet achat fausserait un versement déjà fait : passez par une radiation ou un ajustement, qui laissent une trace.", [
                'periode' => Carbon::parse($servie)->translatedFormat('F Y'),
            ]);
        }

        // Retirer ces actions ne doit pas rendre le compte d'origine négatif :
        // une radiation ou un don les a peut-être déjà fait sortir.
        if ($achat->compte->nombreActions() < (int) $achat->nombre_actions) {
            return __("Le compte :compte n'a plus ces :actions actions : une radiation ou un don les a déjà fait sortir. Reprenez d'abord cette opération.", [
                'compte' => $achat->compte->numero_compte,
                'actions' => (int) $achat->nombre_actions,
            ]);
        }

        return null;
    }

    public static function possible(AchatAction $achat): bool
    {
        return self::raisonDuRefus($achat) === null;
    }

    /**
     * Déplace l'achat. Renvoie le compte qui le porte désormais.
     */
    public static function appliquer(AchatAction $achat, string $motif, ?int $userId): CompteInvestissement
    {
        if (mb_strlen(trim($motif)) < 5) {
            throw ValidationException::withMessages([
                'motif' => __("Dites pourquoi vous changez la catégorie : ce motif est ce que relira la personne qui retrouvera cet achat."),
            ]);
        }

        if ($refus = self::raisonDuRefus($achat)) {
            throw ValidationException::withMessages(['motif' => $refus]);
        }

        return DB::transaction(function () use ($achat, $motif, $userId) {
            $origine = $achat->compte;
            $investisseur = $origine->investisseur;
            $destination = $investisseur->compteOuCree(self::cible($achat));

            // Un compte ouvert après l'achat ne l'aurait pas porté : on aligne
            // son ouverture, comme le fait la saisie d'un achat antidaté.
            if ($achat->date_achat->toDateString() < $destination->date_ouverture->toDateString()) {
                $destination->update(['date_ouverture' => $achat->date_achat->toDateString()]);
            }

            $numeroAvant = $achat->numero_achat;

            $achat->forceFill([
                'compte_id' => $destination->id,
                'numero_achat' => self::numeroPour($achat, $destination->categorie),
            ])->save();

            AuditLog::enregistrer(
                action: 'changement_categorie',
                entite: 'achat',
                entiteId: $achat->id,
                avant: [
                    'numero_achat' => $numeroAvant,
                    'compte' => $origine->numero_compte,
                    'categorie' => $origine->categorie,
                    'nombre_actions' => (int) $achat->nombre_actions,
                ],
                apres: [
                    'numero_achat' => $achat->numero_achat,
                    'compte' => $destination->numero_compte,
                    'categorie' => $destination->categorie,
                    'motif' => trim($motif),
                ],
            );

            self::fermerSiVide($origine);

            return $destination;
        });
    }

    /**
     * Le numéro garde sa valeur. Seuls les numéros repris du classeur portent
     * leur catégorie en suffixe (ACH-628-C, ACH-628-W) : celui-là suit le
     * compte, sauf si le numéro voisin est déjà pris.
     */
    private static function numeroPour(AchatAction $achat, string $categorie): string
    {
        if (! preg_match('/^(.*)-(C|W)$/', $achat->numero_achat, $m)) {
            return $achat->numero_achat;
        }

        $candidat = $m[1] . '-' . ($categorie === 'waqf' ? 'W' : 'C');

        $pris = AchatAction::withoutGlobalScopes()
            ->where('numero_achat', $candidat)
            ->where('id', '!=', $achat->id)
            ->exists();

        return $pris ? $achat->numero_achat : $candidat;
    }

    private static function payeDepuisLeSolde(AchatAction $achat): bool
    {
        return EcritureCompteFinancier::where('reference_type', 'achats_actions')
            ->where('reference_id', $achat->id)
            ->exists();
    }

    /**
     * Un compte que l'erreur seule avait ouvert, et qu'elle laisse vide, part
     * avec elle. Le moindre mouvement — un achat même annulé, une écriture, un
     * dividende, une radiation, un don — le garde.
     */
    private static function fermerSiVide(CompteInvestissement $compte): void
    {
        $occupe = AchatAction::withoutGlobalScopes()->where('compte_id', $compte->id)->exists()
            || \App\Models\Radiation::withoutGlobalScopes()->where('compte_id', $compte->id)->exists()
            || EcritureCompteFinancier::where('compte_id', $compte->id)->exists()
            || \App\Models\Dividende::where('compte_id', $compte->id)->exists()
            || \App\Models\Don::where('compte_source_id', $compte->id)->orWhere('compte_destinataire_id', $compte->id)->exists();

        if (! $occupe) {
            AuditLog::enregistrer(
                action: 'suppression',
                entite: 'compte',
                entiteId: $compte->id,
                avant: ['numero_compte' => $compte->numero_compte, 'motif' => 'vide après changement de catégorie'],
            );

            $compte->delete();
        }
    }
}
