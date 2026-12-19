<?php

namespace App\Livewire\Radiations;

use App\Models\AuditLog;
use App\Models\EcritureCompteFinancier;
use App\Models\Investisseur;
use App\Models\Radiation;
use App\Support\Droits;
use App\Support\Modules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Corriger ce qu'une radiation dit, jamais ce qu'elle vaut.
 *
 * Le pendant de AchatModifier. Le nombre d'actions radiées, le prix, la date et
 * le capital sont des faits datés : ils ont réduit les dividendes des mois
 * suivants et fondé une attestation. Les reprendre passe par l'annulation, tant
 * que le mois n'est pas servi et que rien n'a été versé.
 *
 * Restent les champs qui décrivent sans compter : la référence, le mois prévu
 * pour le versement, la pièce justificative, l'observation saisie.
 */
#[Layout('layouts.app')]
class RadiationModifier extends Component
{
    use WithFileUploads;
    use \App\Support\RestreintAuPortefeuilleGestionnaire;

    public Radiation $radiation;

    public string $reference_facture = '';

    /** Le mois annoncé pour le versement du capital, au format AAAA-MM. */
    public string $mois_previsionnel_paiement = '';

    public string $observations = '';

    public $piece_upload = null;

    /** Le moment du rachat par le Waqf — voir RachatParLeWaqf::MODES. */
    public string $mode_rachat = \App\Support\RachatParLeWaqf::APRES_DELAI;

    public string $motifAnnulation = '';

    public bool $annulationOuverte = false;

    public function mount(Radiation $radiation): void
    {
        $radiation->load('compte.investisseur');

        $this->radiation = $radiation;

        $this->autoriser();

        $this->reference_facture = $radiation->reference_facture ?? '';
        $this->mois_previsionnel_paiement = $radiation->mois_previsionnel_paiement?->format('Y-m') ?? '';
        $this->observations = $radiation->observations ?? '';
        $this->mode_rachat = $radiation->mode_rachat ?? \App\Support\RachatParLeWaqf::APRES_DELAI;
    }

    /** Le choix du rachat n'a de sens que sur une radiation qui en appelle un, et qui compte encore. */
    public function getRachatModifiableProperty(): bool
    {
        return ! $this->radiation->estAnnulee() && \App\Support\RachatParLeWaqf::concerne($this->radiation);
    }

    /** Pourquoi le moment du rachat ne se change plus : il a servi au dividende du Waqf. */
    public function getVerrouRachatProperty(): ?string
    {
        $rachat = $this->radiation->rachat;

        return $rachat ? $rachat->raisonDuVerrou() : null;
    }

    public function getDossierProperty(): Investisseur
    {
        return $this->radiation->compte->investisseur;
    }

    /** Ce qui a déjà été versé au titre de cette radiation. */
    public function getMontantVerseProperty(): float
    {
        return (float) EcritureCompteFinancier::where('reference_type', 'radiations')
            ->where('reference_id', $this->radiation->id)
            ->where('type_ecriture', 'paiement')
            ->sum(DB::raw('ABS(montant)'));
    }

    /**
     * Même règle que pour l'achat : la phrase écrite par l'application — une
     * liquidation de succession par exemple — s'affiche sans se récrire.
     */
    public function getObservationFigeeProperty(): bool
    {
        return filled($this->radiation->observation_cle);
    }

    public function getPeutAnnulerProperty(): bool
    {
        return $this->getRaisonDuVerrouProperty() === null;
    }

    /** Pourquoi l'annulation est fermée, en une phrase. */
    public function getRaisonDuVerrouProperty(): ?string
    {
        if ($verrou = $this->radiation->raisonDuVerrou()) {
            return $verrou;
        }

        // Le rachat par le Waqf porte sur un mois plus tardif : s'il a déjà
        // servi au dividende du Waqf, la radiation ne se reprend plus.
        $rachat = $this->radiation->rachat;

        if ($rachat && ($verrouRachat = $rachat->raisonDuVerrou())) {
            return __("Le rachat :numero par le Waqf ne peut plus être repris : :raison", ['numero' => $rachat->numero_achat, 'raison' => $verrouRachat]);
        }

        if ($this->montantVerse > 0) {
            return __("Cette radiation a déjà donné lieu à un versement de :montant CFA. Reprenez d'abord le versement ; l'annulation ne peut pas rendre un argent déjà sorti.", [
                'montant' => \App\Support\Montant::format($this->montantVerse),
            ]);
        }

        return null;
    }

    protected function rules(): array
    {
        return [
            'reference_facture' => ['nullable', 'string', 'max:100'],
            'mois_previsionnel_paiement' => ['nullable', 'date_format:Y-m'],
            'observations' => ['nullable', 'string', 'max:1000'],
            'piece_upload' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'mode_rachat' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Support\RachatParLeWaqf::MODES))],
        ];
    }

    public function enregistrer(): void
    {
        $this->autoriser();
        $this->validate();

        // Le moment du rachat d'abord : c'est le seul changement qui peut être
        // refusé, et un refus ne doit rien laisser à moitié enregistré.
        if ($this->rachatModifiable && $this->mode_rachat !== ($this->radiation->mode_rachat ?? \App\Support\RachatParLeWaqf::APRES_DELAI)) {
            try {
                \Illuminate\Support\Facades\DB::transaction(fn () => \App\Support\RachatParLeWaqf::changerMode($this->radiation, $this->mode_rachat, \Illuminate\Support\Facades\Auth::id()));
            } catch (\Illuminate\Validation\ValidationException $refus) {
                $this->addError('mode_rachat', $refus->validator->errors()->first('mode_rachat'));

                return;
            }
        }

        $suivis = ['reference_facture', 'mois_previsionnel_paiement', 'observations', 'piece_justificative_path'];

        $avant = $this->lire($suivis);

        $modifications = [
            'reference_facture' => trim($this->reference_facture) ?: null,
            // Le premier du mois, comme à la saisie.
            'mois_previsionnel_paiement' => $this->mois_previsionnel_paiement !== ''
                ? $this->mois_previsionnel_paiement . '-01'
                : null,
        ];

        if (! $this->observationFigee) {
            $modifications['observations'] = $this->observations ?: null;
        }

        // La nouvelle pièce remplace l'ancienne à l'écran ; l'ancien fichier
        // reste sur le disque, une attestation déjà remise pouvant y renvoyer.
        if ($this->piece_upload) {
            $modifications['piece_justificative_path'] = $this->piece_upload->store('radiations', 'local');
        }

        $this->radiation->update($modifications);
        $this->radiation->refresh();

        $apres = $this->lire($suivis);

        $bouges = array_values(array_filter($suivis, fn ($champ) => $avant[$champ] !== $apres[$champ]));

        if ($bouges !== []) {
            AuditLog::enregistrer(
                action: 'modification',
                entite: 'radiation',
                entiteId: $this->radiation->id,
                avant: ['numero_radiation' => $this->radiation->numero_radiation]
                    + array_intersect_key($avant, array_flip($bouges)),
                apres: array_intersect_key($apres, array_flip($bouges)),
            );
        }

        session()->flash('succes', __("Radiation :numero mise à jour.", ['numero' => $this->radiation->numero_radiation]));

        $this->redirectRoute('investisseurs.show', $this->dossier, navigate: true);
    }

    public function basculerAnnulation(): void
    {
        $this->annulationOuverte = ! $this->annulationOuverte;
        $this->resetErrorBag('motifAnnulation');
    }

    public function annuler(): void
    {
        $this->autoriser();

        try {
            \App\Support\Annulation::radiation($this->radiation, $this->motifAnnulation, Auth::id());
        } catch (\Illuminate\Validation\ValidationException $refus) {
            $this->addError('motifAnnulation', $refus->validator->errors()->first('motif'));

            return;
        }

        session()->flash('succes', __("Radiation :numero annulée.", ['numero' => $this->radiation->numero_radiation]));

        $this->redirectRoute('investisseurs.show', $this->dossier, navigate: true);
    }

    /**
     * Les valeurs suivies, en chaînes comparables : la date du mois prévu sort
     * du modèle en objet Carbon, qu'une comparaison stricte ne reconnaîtrait
     * jamais égal à lui-même d'une lecture à l'autre.
     *
     * @return array<string, string|null>
     */
    private function lire(array $champs): array
    {
        $valeurs = [];

        foreach ($champs as $champ) {
            $valeur = $this->radiation->$champ;
            $valeurs[$champ] = $valeur instanceof \DateTimeInterface ? $valeur->format('Y-m-d') : $valeur;
        }

        return $valeurs;
    }

    /** Même contrôle que pour l'achat : droit d'écrire, portefeuille, dossier non gelé. */
    private function autoriser(): void
    {
        Droits::exiger('investisseurs', Modules::ECRITURE);
        $this->assurerAccesGestionnaire($this->dossier);

        abort_if(
            $this->dossier->estDecede(),
            403,
            __("Ce dossier est gelé — l'investisseur est déclaré décédé. Gérez la succession depuis sa fiche."),
        );
    }

    public function render()
    {
        return view('livewire.radiations.radiation-modifier');
    }
}
