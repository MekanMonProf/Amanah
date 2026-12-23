<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AchatAction extends Model
{
    use HasFactory;
    use \App\Models\Concerns\SAnnule;

    protected $table = 'achats_actions';

    protected $fillable = [
        'compte_id', 'numero_achat', 'date_achat', 'type_achat', 'nombre_actions',
        'prix_unitaire', 'montant', 'mode_paiement', 'reference_facture',
        'photo_facture_path', 'observations', 'saisi_par',
        'offert_par_investisseur_id', 'type_present', 'present_pour', 'lien_avec_donateur', 'present_pour_investisseur_id',
        'observation_cle', 'observation_parametres',
        'annule_le', 'annule_par', 'motif_annulation',
        'radiation_id',
    ];

    protected $casts = [
        'date_achat' => 'date',
        'annule_le' => 'datetime',
        'observation_parametres' => 'array',
    ];

    /**
     * Texte à afficher pour l'observation. Traduit quand l'application l'a
     * écrite (une clé est rangée à côté), rendu tel quel quand une personne
     * l'a saisie — voir App\Support\Observation.
     */
    public function getObservationAfficheeAttribute(): string
    {
        return \App\Support\Observation::rendre(
            $this->observation_cle,
            $this->observation_parametres,
            $this->observations,
        );
    }


    public function compte()
    {
        return $this->belongsTo(CompteInvestissement::class, 'compte_id');
    }

    /**
     * Le donateur qui a payé l'achat. Les actions, elles, sont sur le compte institutionnel
     * du Waqf caritatif — d'où la distinction avec compte->investisseur.
     */
    public function offertPar()
    {
        return $this->belongsTo(Investisseur::class, 'offert_par_investisseur_id');
    }

    /**
     * La personne honorée, quand il s'agit d'un investisseur de la plateforme.
     * Nul pour une personne extérieure : seul present_pour est alors renseigné.
     */
    public function presentPourInvestisseur()
    {
        return $this->belongsTo(Investisseur::class, 'present_pour_investisseur_id');
    }

    /** Les reçus joints, du plus ancien au plus récent. */
    public function pieces()
    {
        return $this->hasMany(PieceAchat::class, 'achat_id')->orderBy('id');
    }

    /** Le mois à partir duquel cet achat pèse sur les dividendes. */
    public function moisConcerne(): \Illuminate\Support\Carbon
    {
        return $this->date_achat->copy()->startOfMonth();
    }

    public function compteConcerne()
    {
        return $this->compte;
    }

    /** L'achat est une present : payé par un donateur, comptabilisé au Waqf caritatif. */
    public function estUnPresent(): bool
    {
        return $this->offert_par_investisseur_id !== null;
    }

    /**
     * Le dossier auquel cet achat appartient — celui d'où l'on vient et celui
     * dont les droits commandent.
     *
     * Ce n'est pas toujours le titulaire du compte : les actions d'un présent
     * sont versées au compte institutionnel du Waqf caritatif, alors que
     * l'opération est celle du donateur. Juger le portefeuille sur le compte
     * crédité fermerait la porte au gestionnaire du donateur, qui est
     * précisément la personne concernée.
     */
    public function dossier(): Investisseur
    {
        return $this->estUnPresent()
            ? $this->offertPar
            : $this->compte->investisseur;
    }

    /** Hommage à un défunt (par opposition à un cadeau fait à une personne vivante). */
    /**
     * Les actions viennent-elles d'un réinvestissement de dividendes ?
     *
     * La distinction compte sur une attestation : dans un achat, l'investisseur
     * a versé de l'argent ; ici, ce sont ses bénéfices qui ont été convertis en
     * actions. Parler d'« achat » et de « prix payé » serait inexact, et le
     * document sert précisément de preuve de ce qui s'est passé.
     *
     * L'achat sur solde (« complement ») reste un achat : l'argent est celui de
     * l'investisseur, il a seulement transité par son compte.
     */
    public function estUnReinvestissement(): bool
    {
        return $this->type_achat === 'benefice';
    }

    /**
     * Le rachat par le Waqf des actions d'une radiation — voir
     * App\Support\RachatParLeWaqf. Il n'a pas de vie propre : il naît de la
     * radiation, et ne s'annule qu'avec elle.
     */
    public function estUnRachat(): bool
    {
        return $this->type_achat === 'rachat';
    }

    public function radiation()
    {
        return $this->belongsTo(Radiation::class, 'radiation_id')->withoutGlobalScopes();
    }

    /** Gabarit de la provenance d'un rachat, à rendre avec provenance(). */
    public const PROVENANCE = 'Radiation :numero — :investisseur (:compte)';

    /**
     * D'où vient un rachat par le Waqf : la radiation et l'investisseur sortant.
     * Null pour tout autre achat. Les paramètres se rendent avec le gabarit
     * PROVENANCE, traduit à l'écran, en français dans les exports.
     *
     * @return array{numero: string, investisseur: string, compte: string}|null
     */
    public function provenance(): ?array
    {
        if (! $this->estUnRachat() || ! $this->radiation) {
            return null;
        }

        $compte = $this->radiation->compte;

        return [
            'numero' => $this->radiation->numero_radiation,
            'investisseur' => $compte?->investisseur?->nomAffiche() ?? '—',
            'compte' => $compte?->numero_compte ?? '—',
        ];
    }

    /** La provenance en français, pour les exports ; chaîne vide hors rachat. */
    public function provenanceEnFrancais(): string
    {
        $parametres = $this->provenance();

        return $parametres === null ? '' : strtr(self::PROVENANCE, [
            ':numero' => $parametres['numero'],
            ':investisseur' => $parametres['investisseur'],
            ':compte' => $parametres['compte'],
        ]);
    }

    public function estEnMemoire(): bool
    {
        return $this->estUnPresent() && $this->type_present === 'memoire';
    }

    /**
     * « à la mémoire de » pour un défunt, « au profit de » pour un cadeau à un vivant :
     * la formule sert aussi bien aux attestations qu'aux écrans.
     */
    public function formulePresent(): string
    {
        return $this->estEnMemoire() ? 'à la mémoire de' : 'au profit de';
    }

    /**
     * La même formule en début de phrase. Passe par Str::ucfirst et non ucfirst() :
     * ce dernier travaille octet par octet et mutile le « à » accentué en UTF-8.
     */
    public function formulePresentMajuscule(): string
    {
        return \Illuminate\Support\Str::ucfirst($this->formulePresent());
    }
}
