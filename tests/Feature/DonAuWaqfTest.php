<?php

namespace Tests\Feature;

use App\Livewire\Dons\DonCreate;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\User;
use App\Support\DonAuWaqf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Règle de gestion du 19/12/2026 : tout don fait au Waqf Dolel Xamxam, d'actions
 * commerciales ou waqf, est reçu sur son compte waqf, en actions waqf. Un compte
 * waqf ne donne qu'au Waqf, et seulement ses actions.
 */
class DonAuWaqfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.database' => 'amanah_repetition',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
            'cache.default' => 'array',
        ]);
        DB::purge('mysql');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_un_don_commercial_au_waqf_arrive_sur_son_compte_waqf(): void
    {
        $source = $this->compteAvecActions(20, 'commercial');
        $waqf = Investisseur::waqfCaritatif();
        $commercialDuWaqf = $waqf->compteOuCree('commercial');
        $compteWaqf = $waqf->compteOuCree('waqf');
        $avant = $compteWaqf->nombreActions();

        $this->assertNull(DonAuWaqf::refus($source, $commercialDuWaqf, 'actions'));
        $this->assertNull(DonAuWaqf::refus($source, $compteWaqf, 'actions'), 'Le Waqf est admis même si sa catégorie diffère.');

        $this->donner($source, $commercialDuWaqf, 5);

        $this->assertSame($avant + 5, $compteWaqf->fresh()->nombreActions(), 'Les actions doivent arriver sur le compte waqf du Waqf.');
        $this->assertSame(0, $commercialDuWaqf->fresh()->nombreActions());
        $this->assertSame(15, $source->fresh()->nombreActions());
    }

    public function test_un_compte_waqf_ne_donne_ses_actions_qu_au_waqf(): void
    {
        $source = $this->compteAvecActions(10, 'waqf');
        $autre = $this->compteAvecActions(3, 'waqf');
        $compteWaqf = DonAuWaqf::compteDuWaqf();
        $avant = $compteWaqf->nombreActions();

        $this->assertNotNull(DonAuWaqf::refus($source, $autre, 'actions'), 'Un waqf ne cède pas à un autre investisseur.');
        $this->assertNotNull(DonAuWaqf::refus($source, $compteWaqf, 'solde'), 'Le solde d\'un waqf ne se donne pas.');
        $this->assertNull(DonAuWaqf::refus($source, $compteWaqf, 'actions'));

        $this->donner($source, null, 4);

        $this->assertSame($avant + 4, $compteWaqf->fresh()->nombreActions());
        $this->assertSame(6, $source->fresh()->nombreActions());
    }

    public function test_les_dons_entre_investisseurs_gardent_la_meme_categorie(): void
    {
        $source = $this->compteAvecActions(10, 'commercial');

        $this->assertNull(DonAuWaqf::refus($source, $this->compteAvecActions(1, 'commercial'), 'actions'));
        $this->assertNotNull(DonAuWaqf::refus($source, $this->compteAvecActions(1, 'waqf'), 'actions'));
    }

    public function test_le_waqf_ne_se_donne_rien(): void
    {
        $waqf = Investisseur::waqfCaritatif();

        $this->assertNotNull(DonAuWaqf::refus($waqf->compteOuCree('commercial'), $waqf->compteOuCree('waqf'), 'actions'));

        $this->actingAs($this->personnel())
            ->get(route('dons.creer', $waqf->compteOuCree('waqf')))
            ->assertForbidden();
    }

    public function test_la_recherche_propose_le_waqf_une_seule_fois(): void
    {
        $source = $this->compteAvecActions(10, 'commercial');
        $waqf = Investisseur::waqfCaritatif();
        $waqf->compteOuCree('commercial');
        $compteWaqf = $waqf->compteOuCree('waqf');

        $composant = new DonCreate();
        $composant->compteSource = $source;
        $composant->rechercheDestinataire = 'Dolel Xamxam';

        $resultats = $composant->getResultatsRechercheProperty();

        $this->assertCount(1, $resultats->where('investisseur_id', $waqf->id));
        $this->assertSame($compteWaqf->id, $resultats->firstWhere('investisseur_id', $waqf->id)->id);
    }

    public function test_les_ecrans_montrent_la_regle(): void
    {
        $source = $this->compteAvecActions(10, 'waqf');
        $personnel = $this->personnel();

        $this->actingAs($personnel)->get(route('investisseurs.show', $source->investisseur_id))
            ->assertOk()->assertSee(route('dons.creer', $source));

        $this->actingAs($personnel)->get(route('dons.creer', $source))
            ->assertOk()
            ->assertSee(Investisseur::NOM_WAQF_CARITATIF)
            ->assertSee('reçu en actions waqf')
            ->assertDontSee('Solde (argent)');
    }

    /** Le don tel que l'écran l'enregistre. */
    private function donner(CompteInvestissement $source, ?CompteInvestissement $destinataire, int $actions): void
    {
        $this->actingAs($this->personnel());

        $test = Livewire::test(DonCreate::class, ['compte' => $source]);
        if ($destinataire) {
            $test->call('choisirDestinataire', $destinataire->id);
        }
        $test->set('nombreActions', $actions)
            ->set('dateDon', '2027-02-01')
            ->set('motif', 'Don au Waqf pour essai de la règle')
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertRedirect();
    }

    private function compteAvecActions(int $actions, string $categorie): CompteInvestissement
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z95' . random_int(100, 999),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Don',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        $compte = CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => $categorie,
            'numero_compte' => 'DON-T-' . $investisseur->id,
            'date_ouverture' => '2026-10-01',
            'statut' => 'actif',
        ]);

        $compte->achats()->create([
            'numero_achat' => 'ACH-DT' . random_int(10000, 99999),
            'date_achat' => '2026-10-01',
            'type_achat' => 'initial',
            'nombre_actions' => $actions,
            'prix_unitaire' => 25000,
            'montant' => 25000 * $actions,
        ]);

        return $compte;
    }

    private function personnel(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Don',
            'email' => 'don.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
