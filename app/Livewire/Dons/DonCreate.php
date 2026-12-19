<?php

namespace App\Livewire\Dons;

use App\Models\CompteInvestissement;
use App\Models\Don;
use App\Models\Investisseur;
use App\Support\DonAuWaqf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class DonCreate extends Component
{
    use WithFileUploads;
    use \App\Support\RestreintAuPortefeuilleGestionnaire;

    public CompteInvestissement $compteSource;

    #[Validate('required|in:actions,solde')]
    public string $typeDon = 'actions';

    public string $rechercheDestinataire = '';
    public ?int $compteDestinataireId = null;
    public ?string $nomDestinataireChoisi = null;

    #[Validate('nullable|integer|min:1')]
    public ?int $nombreActions = null;

    #[Validate('nullable|numeric|min:1')]
    public ?float $montant = null;

    #[Validate('required|date')]
    public string $dateDon;

    #[Validate('required|string|min:15|max:1000')]
    public string $motif = '';

    #[Validate('nullable|file|mimes:jpg,jpeg,png,pdf|max:5120')]
    public $pieceJustificativeUpload = null;

    public function mount(CompteInvestissement $compte): void
    {
        $this->assurerAccesGestionnairePourCompte($compte);
        $this->compteSource = $compte;
        $this->dateDon = now()->toDateString();

        abort_if($compte->investisseur->estDecede(), 403, __("Ce compte est gelé — l'investisseur est déclaré décédé. Gérez la succession depuis sa fiche."));

        $this->interdireSiCessionRefusee();

        if (DonAuWaqf::versLeWaqfSeulement($compte)) {
            $this->typeDon = 'actions';
            $this->nomDestinataireChoisi = $this->libelleDuWaqf();
        }
    }

    /** Un compte waqf ne donne qu'au Waqf, et seulement ses actions. */
    public function getVersLeWaqfSeulementProperty(): bool
    {
        return DonAuWaqf::versLeWaqfSeulement($this->compteSource);
    }

    protected function libelleDuWaqf(): string
    {
        $numero = CompteInvestissement::where('investisseur_id', DonAuWaqf::idDuWaqf())
            ->where('categorie', 'waqf')
            ->value('numero_compte');

        return Investisseur::NOM_WAQF_CARITATIF . ($numero ? ' (' . $numero . ')' : '')
            . ' — ' . __("reçu en actions waqf");
    }

    /**
     * Un compte dont la catégorie interdit la cession ne donne rien, sauf ses
     * actions au Waqf Dolel Xamxam (règle du 19/12/2026) : ce qui reste dans le
     * waqf ne perd pas son inaliénabilité. Le Waqf lui-même, lui, ne cède rien.
     *
     * La règle était affichée depuis toujours — « Cession autorisée : Non » sur
     * un waqf — mais aucun code ne la lisait : un compte waqf pouvait donner ses
     * actions à un autre compte waqf. Annoncer l'inaliénabilité du capital sans
     * l'appliquer est pire que de ne rien annoncer.
     */
    protected function interdireSiCessionRefusee(): void
    {
        $refusee = DonAuWaqf::versLeWaqfSeulement($this->compteSource)
            && DonAuWaqf::estAuWaqf($this->compteSource);

        abort_if($refusee, 403, __(
            "La catégorie :categorie n'autorise pas la cession : le capital y est immobilisé, ni les parts ni le solde ne peuvent être donnés.",
            ['categorie' => \App\Support\Libelles::categorie($this->compteSource->categorie)],
        ));
    }

    /**
     * Les comptes de la même catégorie, et le Waqf quelle que soit la sienne :
     * un don au Waqf arrive toujours sur son compte waqf. Le Waqf n'apparaît
     * qu'une fois, sous son compte waqf s'il en a un.
     */
    public function getResultatsRechercheProperty()
    {
        if ($this->versLeWaqfSeulement || strlen($this->rechercheDestinataire) < 2) {
            return collect();
        }

        $waqfId = DonAuWaqf::estAuWaqf($this->compteSource) ? null : DonAuWaqf::idDuWaqf();
        $recherche = $this->rechercheDestinataire;

        return CompteInvestissement::where('id', '!=', $this->compteSource->id)
            ->where('statut', 'actif')
            ->where(function ($q) use ($waqfId) {
                $q->where('categorie', $this->compteSource->categorie)
                  ->where('investisseur_id', '!=', DonAuWaqf::idDuWaqf() ?? 0);
                if ($waqfId) {
                    $q->orWhere('investisseur_id', $waqfId);
                }
            })
            ->whereHas('investisseur', function ($q) use ($recherche) {
                $q->where('nom', 'like', "%{$recherche}%")
                  ->orWhere('prenom', 'like', "%{$recherche}%")
                  ->orWhere('raison_sociale', 'like', "%{$recherche}%")
                  ->orWhere('identifiant_externe', 'like', "%{$recherche}%");
            })
            ->with('investisseur')
            ->limit(30)
            ->get()
            ->sortByDesc(fn ($compte) => $compte->investisseur_id === $waqfId && $compte->categorie === 'waqf')
            ->unique(fn ($compte) => $compte->investisseur_id === $waqfId ? 'waqf' : $compte->id)
            ->take(8)
            ->values();
    }

    public function choisirDestinataire(int $compteId): void
    {
        $compte = CompteInvestissement::with('investisseur')->findOrFail($compteId);

        // La recherche affichée ne propose déjà que les comptes admis, mais cette méthode
        // est appelable directement (requête Livewire forgée) — on revalide donc ici aussi.
        $refus = DonAuWaqf::refus($this->compteSource, $compte, 'actions');
        abort_if($refus !== null, 403, $refus ?? '');

        $this->compteDestinataireId = $compte->id;
        $this->nomDestinataireChoisi = DonAuWaqf::estAuWaqf($compte)
            ? $this->libelleDuWaqf()
            : $compte->investisseur->nomAffiche() . ' (' . $compte->numero_compte . ')';
        $this->rechercheDestinataire = '';
    }

    public function retirerDestinataire(): void
    {
        $this->compteDestinataireId = null;
        $this->nomDestinataireChoisi = null;
    }

    public function enregistrer(): void
    {
        // Revalidé ici et pas seulement au chargement : rien n'empêche une requête
        // forgée d'appeler directement cette méthode.
        $this->interdireSiCessionRefusee();

        $this->validate();

        // Un compte waqf n'a qu'un destinataire possible : le Waqf. Sinon, le compte
        // choisi est une propriété Livewire publique, potentiellement falsifiable via
        // une requête forgée — on revalide donc la règle métier ici, pas seulement à
        // la sélection dans choisirDestinataire().
        if ($this->versLeWaqfSeulement) {
            $compteChoisi = DonAuWaqf::compteDuWaqf();
        } elseif ($this->compteDestinataireId) {
            $compteChoisi = CompteInvestissement::with('investisseur')->findOrFail($this->compteDestinataireId);
        } else {
            $this->addError('rechercheDestinataire', __("Choisissez un investisseur destinataire."));
            return;
        }

        $refus = DonAuWaqf::refus($this->compteSource, $compteChoisi, $this->typeDon);
        if ($refus !== null) {
            $this->addError($this->versLeWaqfSeulement ? 'typeDon' : 'rechercheDestinataire', $refus);
            return;
        }

        if ($this->typeDon === 'actions') {
            if (! $this->nombreActions) {
                $this->addError('nombreActions', __("Indiquez le nombre d'actions à donner."));
                return;
            }
            if ($this->nombreActions > $this->compteSource->nombreActions()) {
                $this->addError('nombreActions', __("Impossible de donner plus d'actions que détenues (:detenues).", ['detenues' => $this->compteSource->nombreActions()]));
                return;
            }
        } else {
            if (! $this->montant) {
                $this->addError('montant', __("Indiquez le montant à donner."));
                return;
            }
            if ($this->montant > $this->compteSource->solde()) {
                $this->addError('montant', __("Le montant dépasse le solde disponible (:solde).", ['solde' => \App\Support\Montant::avecDevise($this->compteSource->solde())]));
                return;
            }
        }

        $cheminPiece = null;
        if ($this->pieceJustificativeUpload) {
            $cheminPiece = $this->pieceJustificativeUpload->store('dons', 'local');
        }

        $compteDestinataire = DB::transaction(function () use ($compteChoisi, $cheminPiece) {
            // Pour le Waqf, c'est toujours son compte waqf qui reçoit (règle du 19/12/2026).
            $compteDestinataire = DonAuWaqf::compteQuiRecoit($compteChoisi, $this->dateDon);

            $don = Don::create([
                'compte_source_id' => $this->compteSource->id,
                'compte_destinataire_id' => $compteDestinataire->id,
                'type_don' => $this->typeDon,
                'nombre_actions' => $this->typeDon === 'actions' ? $this->nombreActions : null,
                'prix_unitaire_action' => $this->typeDon === 'actions' ? $this->compteSource->politique()?->prix_unitaire_action : null,
                'montant' => $this->typeDon === 'solde' ? $this->montant : null,
                'date_don' => $this->dateDon,
                'motif' => $this->motif,
                'piece_justificative_path' => $cheminPiece,
                'created_by' => Auth::id(),
            ]);

            if ($this->typeDon === 'solde') {
                $this->compteSource->ajouterEcriture(
                    type: 'don_sortant',
                    montant: -$this->montant,
                    dateEcriture: $this->dateDon,
                    referenceType: 'dons',
                    referenceId: $don->id,
                    observationCle: \App\Support\Observation::DON_SORTANT,
                    observationParametres: ['beneficiaire' => $compteDestinataire->investisseur->nomAffiche(), 'motif' => $this->motif],
                    userId: Auth::id(),
                );

                $compteDestinataire->ajouterEcriture(
                    type: 'don_entrant',
                    montant: $this->montant,
                    dateEcriture: $this->dateDon,
                    referenceType: 'dons',
                    referenceId: $don->id,
                    observationCle: \App\Support\Observation::DON_ENTRANT,
                    observationParametres: ['donateur' => $this->compteSource->investisseur->nomAffiche(), 'motif' => $this->motif],
                    userId: Auth::id(),
                );

                $compteDestinataire->tenterReinvestissementAutomatique(Auth::id());
            }

            \App\Models\AuditLog::enregistrer(
                action: 'don',
                entite: 'compte_investissement',
                entiteId: $this->compteSource->id,
                apres: [
                    'de' => $this->compteSource->numero_compte,
                    'vers' => $compteDestinataire->numero_compte,
                    'type' => $this->typeDon,
                    'nombre_actions' => $this->nombreActions,
                    'montant' => $this->montant,
                    'motif' => $this->motif,
                ],
            );

            return $compteDestinataire;
        });

        session()->flash('succes', DonAuWaqf::estAuWaqf($compteDestinataire)
            ? __("Don enregistré : reçu par le :waqf sur son compte :compte, en actions waqf.", ['waqf' => Investisseur::NOM_WAQF_CARITATIF, 'compte' => $compteDestinataire->numero_compte])
            : __("Don enregistré avec succès."));

        $this->redirectRoute('investisseurs.show', $this->compteSource->investisseur, navigate: true);
    }

    public function render()
    {
        return view('livewire.dons.don-create');
    }
}
