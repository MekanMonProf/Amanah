<?php

namespace App\Support;

use App\Models\AchatAction;
use App\Models\AuditLog;
use App\Models\Investisseur;
use App\Models\ParametreDividende;
use App\Models\Radiation;
use Illuminate\Support\Carbon;

/**
 * Le rachat des actions radiées par le Waqf Dolel Xamxam.
 *
 * Règle de gestion du 18/12/2026 : toute action radiée est rachetée par le
 * Waqf, sur son compte waqf. Le nombre d'actions en circulation ne baisse donc
 * plus à chaque sortie ; elles changent de mains.
 *
 * Le versement à l'investisseur sortant ne change pas : la radiation porte
 * toujours son capital à son solde, et le module de paiement le lui remet. Le
 * rachat est un achat payé de l'extérieur — il ne touche pas le solde du Waqf.
 *
 * La date est celle où l'investisseur cesse de toucher le dividende. Une
 * action radiée le jour D compte encore pour lui tant que la fin du mois tombe
 * avant D + délai (voir CompteInvestissement::actionsRetenuesPourDividende) ;
 * le Waqf la détient à la fin d'un mois dès que ce mois finit à D + délai ou
 * après. Les deux périodes se touchent sans se recouvrir : aucune action n'est
 * payée deux fois, aucune ne manque un mois.
 */
class RachatParLeWaqf
{
    /** Le jour où le Waqf devient propriétaire des actions de cette radiation. */
    public static function dateDuRachat(Radiation $radiation): Carbon
    {
        return $radiation->date_radiation->copy()
            ->addDays(ParametreDividende::actuel()->delai_radiation_jours);
    }

    /**
     * Le Waqf ne se rachète pas à lui-même : une radiation sur l'un de ses
     * propres comptes n'appelle pas de rachat.
     */
    public static function concerne(Radiation $radiation): bool
    {
        $investisseur = $radiation->compte?->investisseur;

        return $investisseur !== null && ! $investisseur->estWaqfCaritatif();
    }

    /**
     * Enregistre le rachat d'une radiation. Ne fait rien si elle n'en appelle
     * pas, ou si le rachat existe déjà — l'appel peut donc se répéter.
     */
    public static function pour(Radiation $radiation, ?int $userId = null): ?AchatAction
    {
        if (! self::concerne($radiation)) {
            return null;
        }

        $existant = AchatAction::withoutGlobalScopes()->where('radiation_id', $radiation->id)->first();

        if ($existant !== null) {
            return $existant;
        }

        $compte = Investisseur::waqfCaritatif()->compteOuCree('waqf');
        $date = self::dateDuRachat($radiation);

        if ($date->toDateString() < $compte->date_ouverture->toDateString()) {
            $compte->update(['date_ouverture' => $date->toDateString()]);
        }

        $parametres = [
            'numero' => $radiation->numero_radiation,
            'investisseur' => $radiation->compte->investisseur->nomAffiche(),
        ];

        $rachat = $compte->achats()->create([
            'numero_achat' => self::numero($radiation),
            'date_achat' => $date->toDateString(),
            'type_achat' => 'rachat',
            'nombre_actions' => (int) $radiation->nombre_actions_radiees,
            'prix_unitaire' => $radiation->prix_unitaire_action,
            'montant' => $radiation->montant_total,
            'radiation_id' => $radiation->id,
            'saisi_par' => $userId,
            'observations' => Observation::francais(Observation::RACHAT_RADIATION, $parametres),
            'observation_cle' => Observation::RACHAT_RADIATION,
            'observation_parametres' => $parametres,
        ]);

        AuditLog::enregistrer(
            action: 'creation',
            entite: 'achat',
            entiteId: $rachat->id,
            apres: [
                'numero_achat' => $rachat->numero_achat,
                'compte' => $compte->numero_compte,
                'nombre_actions' => (int) $rachat->nombre_actions,
                'radiation' => $radiation->numero_radiation,
                'date_achat' => $rachat->date_achat->toDateString(),
            ],
        );

        return $rachat;
    }

    /** RACH- suivi du numéro de la radiation : on retrouve l'une par l'autre. */
    public static function numero(Radiation $radiation): string
    {
        return 'RACH-' . $radiation->numero_radiation;
    }
}
