<?php

namespace Tests\Feature;

use App\Livewire\Radiations\RadiationModifier;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\Radiation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * La correction d'une radiation : ses mentions, et rien de plus.
 *
 * Le pendant de AchatCorrectionTest. Les actions radiées, le prix, la date et
 * le capital restent hors d'atteinte, même pour qui s'adresse au composant
 * sans passer par le formulaire ; le reste — référence, mois prévu, pièce,
 * observation — se rouvre.
 */
class RadiationCorrectionTest extends TestCase
{
    /** Livewire::test écrit hors de la transaction : on efface à la main. */
    private array $aEffacer = [];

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
        Storage::fake('local');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        foreach (['audit_logs', 'ecritures_compte_financier', 'radiations', 'achats_actions', 'comptes_investissement', 'investisseurs', 'gestionnaires', 'users'] as $table) {
            if ($ids = $this->aEffacer[$table] ?? null) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        }

        parent::tearDown();
    }

    public function test_les_mentions_se_corrigent(): void
    {
        [$radiation, $personnel] = $this->radiation();

        Livewire::actingAs($personnel)
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->set('reference_facture', 'BORD-2026-41')
            ->set('mois_previsionnel_paiement', '2027-01')
            ->set('observations', 'Versement prévu après la clôture.')
            ->call('enregistrer')
            ->assertHasNoErrors();

        $relue = Radiation::findOrFail($radiation->id);

        $this->assertSame('BORD-2026-41', $relue->reference_facture);
        $this->assertSame('2027-01-01', $relue->mois_previsionnel_paiement->toDateString());
        $this->assertSame('Versement prévu après la clôture.', $relue->observations);
    }

    public function test_les_montants_restent_hors_d_atteinte(): void
    {
        [$radiation, $personnel] = $this->radiation();

        $essai = Livewire::actingAs($personnel)->test(RadiationModifier::class, ['radiation' => $radiation]);

        foreach (['nombre_actions_radiees' => 99, 'prix_unitaire_action' => 1, 'montant_total' => 1, 'date_radiation' => '2020-01-01'] as $champ => $valeur) {
            try {
                $essai->set($champ, $valeur);
                $this->fail("Le composant a accepté de poser « {$champ} ».");
            } catch (\Throwable $refus) {
                $this->assertStringContainsString($champ, $refus->getMessage());
            }
        }

        $essai->call('enregistrer')->assertHasNoErrors();

        $relue = Radiation::findOrFail($radiation->id);

        $this->assertSame(4, (int) $relue->nombre_actions_radiees);
        $this->assertSame(100000.0, (float) $relue->montant_total);
        $this->assertSame('2026-12-05', $relue->date_radiation->toDateString());
    }

    public function test_une_observation_ecrite_par_la_plateforme_ne_se_recrit_pas(): void
    {
        [$radiation, $personnel] = $this->radiation([
            'observation_cle' => \App\Support\Observation::RADIATION_CAPITAL,
            'observation_parametres' => ['numero' => 'R-X', 'actions' => 4],
            'observations' => 'Phrase de la plateforme',
        ]);

        Livewire::actingAs($personnel)
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->assertSet('observationFigee', true)
            ->set('observations', 'Texte substitué')
            ->call('enregistrer');

        $this->assertSame('Phrase de la plateforme', Radiation::findOrFail($radiation->id)->observations);
    }

    public function test_l_annulation_passe_par_l_ecran(): void
    {
        [$radiation, $personnel] = $this->radiation();
        $compte = $radiation->compte;

        $this->assertSame(16, $compte->nombreActions());

        Livewire::actingAs($personnel)
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->assertSet('peutAnnuler', true)
            ->set('motifAnnulation', 'Saisie erronée')
            ->call('annuler')
            ->assertHasNoErrors();

        $this->assertSame(20, $compte->fresh()->nombreActions());
        $this->assertNotNull(Radiation::avecAnnulees()->find($radiation->id)->annule_le);
    }

    public function test_une_radiation_versee_ne_propose_pas_l_annulation(): void
    {
        [$radiation, $personnel] = $this->radiation();

        $this->aEffacer['ecritures_compte_financier'][] = $radiation->compte->ajouterEcriture(
            type: 'paiement',
            montant: -100000,
            dateEcriture: '2026-12-06',
            referenceType: 'radiations',
            referenceId: $radiation->id,
        )->id;

        Livewire::actingAs($personnel)
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->assertSet('peutAnnuler', false)
            ->assertSee('Reprenez d');
    }

    public function test_un_gestionnaire_ne_corrige_pas_hors_de_son_portefeuille(): void
    {
        [$radiation] = $this->radiation();

        $intrus = $this->utilisateur('gestionnaire');
        $this->aEffacer['gestionnaires'][] = Gestionnaire::create(['user_id' => $intrus->id, 'actif' => true])->id;

        Livewire::actingAs($intrus->fresh())
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->assertForbidden();
    }

    public function test_le_role_lecture_ne_corrige_pas(): void
    {
        [$radiation] = $this->radiation();

        Livewire::actingAs($this->utilisateur('lecture'))
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->assertForbidden();
    }

    public function test_une_visite_sans_changement_n_ecrit_rien_au_journal(): void
    {
        [$radiation, $personnel] = $this->radiation();

        $avant = DB::table('audit_logs')->count();

        Livewire::actingAs($personnel)
            ->test(RadiationModifier::class, ['radiation' => $radiation])
            ->call('enregistrer');

        $this->assertSame($avant, DB::table('audit_logs')->count());
    }

    // ---- Les pièces du décor ----------------------------------------------

    /** @return array{0: Radiation, 1: User} */
    private function radiation(array $attributs = []): array
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z90' . random_int(100, 999),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Radiation',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);
        $this->aEffacer['investisseurs'][] = $investisseur->id;

        $compte = CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => 'commercial',
            'numero_compte' => 'RC-' . $investisseur->id,
            'date_ouverture' => '2026-11-01',
        ]);
        $this->aEffacer['comptes_investissement'][] = $compte->id;

        $achat = $compte->achats()->create([
            'numero_achat' => 'ACH-RC' . random_int(1000, 9999),
            'date_achat' => '2026-11-05',
            'type_achat' => 'initial',
            'nombre_actions' => 20,
            'prix_unitaire' => 25000,
            'montant' => 500000,
        ]);
        $this->aEffacer['achats_actions'][] = $achat->id;

        // Décembre : aucun barème, la radiation reste annulable.
        $radiation = Radiation::create(array_merge([
            'compte_id' => $compte->id,
            'numero_radiation' => 'R-RC' . random_int(1000, 9999),
            'date_radiation' => '2026-12-05',
            'nombre_actions_radiees' => 4,
            'prix_unitaire_action' => 25000,
            'montant_total' => 100000,
        ], $attributs));
        $this->aEffacer['radiations'][] = $radiation->id;

        return [$radiation->load('compte.investisseur'), $this->utilisateur('administrateur')];
    }

    private function utilisateur(string $role): User
    {
        $utilisateur = User::create([
            'nom' => 'Essai',
            'prenom' => 'Radiation',
            'email' => 'rc.' . random_int(10000, 99999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => $role,
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
        $this->aEffacer['users'][] = $utilisateur->id;

        return $utilisateur;
    }
}
