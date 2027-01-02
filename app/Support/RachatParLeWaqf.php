<?php

namespace App\Support;

use App\Models\AchatAction;
use App\Models\AuditLog;
use App\Models\BaremeDividende;
use App\Models\EcritureCompteFinancier;
use App\Models\Investisseur;
use App\Models\ParametreDividende;
use App\Models\Radiation;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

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
 * Le moment du rachat se choisit radiation par radiation (demande du
 * 19/12/2026) — voir MODES :
 *
 *   Après le délai : la radiation + le délai de radiation, sans dépasser le
 *   premier jour du mois suivant (voir finDuDelai). C'est le choix par défaut,
 *   et le seul qui ne paie aucun mois deux fois. Une action radiée dans la
 *   fenêtre de sortie compte pour l'investisseur le mois de sa radiation, et ce
 *   mois seulement (voir CompteInvestissement::actionsRetenuesPourDividende) ;
 *   le Waqf la détient dès la fin du mois suivant. Les deux périodes se
 *   touchent sans se recouvrir.
 *
 *   Le jour de la radiation : le Waqf compte les actions tout de suite ;
 *   pendant le délai, l'investisseur sortant les compte aussi.
 *
 *   Le jour du versement : le rachat n'existe qu'une fois le capital
 *   entièrement versé, et jamais avant la fin du délai. Jusque-là, les
 *   actions ne sont à personne. C'est le choix proposé par défaut depuis le
 *   02/01/2027 : le Waqf ne devient propriétaire que de ce qu'il a payé.
 *   Avec la règle de sortie à 0 jour, un paiement immédiat rachète le jour
 *   même, et le Waqf touche le dividende du mois de la radiation à la place
 *   de l'investisseur sortant (décision du 02/01/2027).
 */
class RachatParLeWaqf
{
    public const APRES_DELAI = 'apres_delai';
    public const JOUR_RADIATION = 'jour_radiation';
    public const JOUR_VERSEMENT = 'jour_versement';

    /** Le moment coché d'avance sur l'écran de radiation. */
    public const PAR_DEFAUT = self::JOUR_VERSEMENT;

    /** Les trois moments possibles, dans l'ordre où l'écran les propose. */
    public const MODES = [
        self::APRES_DELAI => 'Après le délai de radiation',
        self::JOUR_RADIATION => 'Le jour de la radiation',
        self::JOUR_VERSEMENT => 'Le jour du versement',
    ];

    public static function delai(): int
    {
        return (int) ParametreDividende::actuel()->delai_radiation_jours;
    }

    /**
     * La date que donnerait un mode, pour une radiation à telle date. Null pour
     * le jour du versement, qu'on ne connaît pas d'avance.
     */
    public static function dateSelon(string $mode, Carbon|string $dateRadiation): ?Carbon
    {
        $date = Carbon::parse($dateRadiation)->startOfDay();

        return match ($mode) {
            self::JOUR_RADIATION => $date,
            self::JOUR_VERSEMENT => null,
            default => self::finDuDelai($date),
        };
    }

    /**
     * Le jour où l'investisseur sortant cesse de compter, et où le Waqf prend le
     * relais : la radiation plus le délai, mais jamais au-delà du premier jour du
     * mois suivant.
     *
     * Une radiation qui tombe dans la fenêtre de sortie touche le dividende de
     * son mois, et de lui seul (voir CompteInvestissement::actionsRetenuesPourDividende).
     * Le Waqf doit donc détenir les actions à la fin du mois suivant. Radiée le
     * 31 mars, D + 31 jours donnerait le 1er mai : avril ne serait payé à personne.
     * Le 1er avril ne laisse aucun trou.
     */
    public static function finDuDelai(Carbon|string $dateRadiation): Carbon
    {
        $date = Carbon::parse($dateRadiation)->startOfDay();

        return $date->copy()->addDays(self::delai())
            ->min($date->copy()->startOfMonth()->addMonthNoOverflow());
    }

    /**
     * Le jour où le Waqf devient propriétaire des actions de cette radiation.
     * Null tant que, au jour du versement, le capital n'est pas entièrement versé.
     */
    public static function dateDuRachat(Radiation $radiation): ?Carbon
    {
        if (($radiation->mode_rachat ?? self::APRES_DELAI) !== self::JOUR_VERSEMENT) {
            return self::dateSelon($radiation->mode_rachat ?? self::APRES_DELAI, $radiation->date_radiation);
        }

        $versement = self::dateDuVersementComplet($radiation);

        if ($versement === null) {
            return null;
        }

        // Jamais avant la fin du délai : tant que l'investisseur sortant touche
        // le dividende du mois de sa radiation, le Waqf ne peut pas le toucher
        // aussi. Avec la règle de sortie à 0 jour, la fin du délai est la
        // radiation elle-même, et un paiement immédiat rachète le jour même.
        $versement = $versement->max(self::finDuDelai($radiation->date_radiation));

        // Un versement saisi après coup dans un mois déjà distribué ne peut pas
        // y loger le rachat : ce dividende est versé. Le Waqf prend les actions
        // au premier jour encore ouvert.
        $libre = self::premierJourLibre();

        return $libre !== null && $versement->lt($libre) ? $libre : $versement;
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
     * Ce qui empêche de choisir ce mode pour cette radiation, en une phrase.
     * Null quand rien ne l'empêche. Sert à la saisie comme à la correction.
     */
    public static function refusDuMode(string $mode, Carbon|string $dateRadiation, ?Radiation $radiation = null): ?string
    {
        if (! array_key_exists($mode, self::MODES)) {
            return __("Choisissez le moment du rachat par le Waqf.");
        }

        // Le rachat déjà en place a peut-être servi au dividende du Waqf.
        $rachat = $radiation?->rachat;

        if ($rachat && ($verrou = $rachat->raisonDuVerrou())) {
            return __("Le rachat :numero par le Waqf ne peut plus être repris : :raison", ['numero' => $rachat->numero_achat, 'raison' => $verrou]);
        }

        $date = $mode === self::JOUR_VERSEMENT && $radiation
            ? self::dateDuRachat(tap(clone $radiation, fn ($r) => $r->mode_rachat = $mode))
            : self::dateSelon($mode, $dateRadiation);

        if ($date !== null && ($mois = self::moisServi($date))) {
            return __("Le dividende de :periode a déjà été distribué au Waqf : un rachat à cette date le fausserait. Choisissez un autre moment.", ['periode' => $mois]);
        }

        return null;
    }

    /**
     * Enregistre le rachat d'une radiation. Ne fait rien si elle n'en appelle
     * pas, si sa date n'est pas encore connue, ou si le rachat existe déjà —
     * l'appel peut donc se répéter, après chaque versement par exemple.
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

        $date = self::dateDuRachat($radiation);

        if ($date === null) {
            return null;
        }

        $compte = Investisseur::waqfCaritatif()->compteOuCree('waqf');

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
                'mode_rachat' => $radiation->mode_rachat ?? self::APRES_DELAI,
                'date_achat' => $rachat->date_achat->toDateString(),
            ],
        );

        return $rachat;
    }

    /**
     * Change le moment du rachat d'une radiation déjà enregistrée. Le rachat
     * en place est redaté, retiré (au jour du versement, tant que rien n'est
     * versé) ou créé, selon le cas.
     */
    public static function changerMode(Radiation $radiation, string $mode, ?int $userId = null): void
    {
        $ancien = $radiation->mode_rachat ?? self::APRES_DELAI;

        if ($mode === $ancien) {
            return;
        }

        if ($refus = self::refusDuMode($mode, $radiation->date_radiation, $radiation)) {
            throw ValidationException::withMessages(['mode_rachat' => $refus]);
        }

        $rachat = $radiation->rachat;
        $dateAvant = $rachat?->date_achat?->toDateString();

        $radiation->forceFill(['mode_rachat' => $mode])->save();
        $nouvelleDate = self::dateDuRachat($radiation);

        if ($rachat && $nouvelleDate === null) {
            // Un rachat qui n'a encore servi à aucun dividende et que la règle
            // ne justifie plus : il part, le journal garde sa trace.
            $rachat->delete();
        } elseif ($rachat) {
            $rachat->forceFill(['date_achat' => $nouvelleDate->toDateString()])->save();
        } else {
            $rachat = self::pour($radiation, $userId);
        }

        AuditLog::enregistrer(
            action: 'modification',
            entite: 'radiation',
            entiteId: $radiation->id,
            avant: ['numero_radiation' => $radiation->numero_radiation, 'mode_rachat' => $ancien, 'date_rachat' => $dateAvant],
            apres: ['mode_rachat' => $mode, 'date_rachat' => $nouvelleDate?->toDateString()],
        );
    }

    /** RACH- suivi du numéro de la radiation : on retrouve l'une par l'autre. */
    public static function numero(Radiation $radiation): string
    {
        return 'RACH-' . $radiation->numero_radiation;
    }

    /** Le jour où le capital de la radiation a été entièrement versé, s'il l'a été. */
    private static function dateDuVersementComplet(Radiation $radiation): ?Carbon
    {
        $verse = 0.0;
        $du = (float) $radiation->montant_total;

        $versements = EcritureCompteFinancier::where('reference_type', 'radiations')
            ->where('reference_id', $radiation->id)
            ->where('type_ecriture', 'paiement')
            ->orderBy('date_ecriture')->orderBy('id')
            ->get(['montant', 'date_ecriture']);

        foreach ($versements as $versement) {
            $verse += abs((float) $versement->montant);

            if ($verse + 0.005 >= $du) {
                return Carbon::parse($versement->date_ecriture)->startOfDay();
            }
        }

        return null;
    }

    /** Le premier jour après le dernier mois distribué au Waqf. */
    private static function premierJourLibre(): ?Carbon
    {
        $dernier = BaremeDividende::where('categorie', 'waqf')->max('periode');

        return $dernier ? Carbon::parse($dernier)->endOfMonth()->addDay()->startOfDay() : null;
    }

    /** Le mois distribué au Waqf où tomberait cette date, ou null. */
    private static function moisServi(Carbon $date): ?string
    {
        $servi = BaremeDividende::where('categorie', 'waqf')
            ->whereDate('periode', '>=', $date->copy()->startOfMonth()->toDateString())
            ->orderBy('periode')
            ->value('periode');

        return $servi ? Carbon::parse($servi)->translatedFormat('F Y') : null;
    }
}
