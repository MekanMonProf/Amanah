<?php

namespace Tests\Feature;

use App\Livewire\Investisseurs\InvestisseurIndex;
use App\Livewire\TableauDeBord;
use App\Models\Investisseur;
use App\Models\Radiation;
use App\Models\User;
use App\Support\Completude;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les trois tuiles du tableau de bord qui ne disaient rien d'utile :
 * les radiations résumées en un seul chiffre, les dividendes « de ce mois-ci »
 * toujours à zéro, et des dossiers incomplets comptés sans dire ce qui manque.
 */
class TableauDeBordTest extends TestCase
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
        Completude::oublier();

        $this->actingAs(User::create([
            'nom' => 'Essai',
            'prenom' => 'Tableau de bord',
            'email' => 'tableau.de.bord@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_un_trop_verse_ne_masque_plus_un_du(): void
    {
        $avant = Livewire::test(TableauDeBord::class)->viewData('radiations');

        $due = $this->radiation('ESSAI-DU', 100000, verse: 0);
        $tropPayee = $this->radiation('ESSAI-TROP', 75000, verse: 75075);
        $annulee = $this->radiation('ESSAI-ANNULEE', 50000, verse: 0, annulee: true);

        $apres = Livewire::test(TableauDeBord::class)->viewData('radiations');

        // L'ancien calcul aurait retranché les 75 CFA de trop des 100 000 dus.
        $this->assertEqualsWithDelta($avant['montantAVerser'] + 100000, $apres['montantAVerser'], 0.01);
        $this->assertEqualsWithDelta($avant['montantTropVerse'] + 75, $apres['montantTropVerse'], 0.01);

        $ids = fn ($lignes) => $lignes->pluck('radiation.id')->all();
        $this->assertContains($due->id, $ids($apres['aVerser']));
        $this->assertContains($tropPayee->id, $ids($apres['tropVerse']));
        $this->assertNotContains($annulee->id, array_merge($ids($apres['aVerser']), $ids($apres['tropVerse'])));
    }

    public function test_les_mois_clos_sans_bareme_sont_annonces_a_distribuer(): void
    {
        Carbon::setTestNow('2027-01-01 10:00:00');
        DB::table('baremes_dividendes')->where('periode', '>', '2026-08-01')->delete();

        $distribution = Livewire::test(TableauDeBord::class)
            ->assertSee('mois de dividendes à distribuer')
            ->viewData('distribution');

        $this->assertSame('2026-08-01', $distribution['dernier']->toDateString());
        $this->assertSame(4, $distribution['enAttente']);
        $this->assertSame('2026-09-01', $distribution['premier']->toDateString());
        $this->assertSame('2026-12-01', $distribution['jusquA']->toDateString());
    }

    public function test_le_mois_en_cours_ne_compte_pas_tant_qu_il_n_est_pas_clos(): void
    {
        Carbon::setTestNow('2026-09-15 10:00:00');
        DB::table('baremes_dividendes')->where('periode', '>', '2026-08-01')->delete();

        $distribution = Livewire::test(TableauDeBord::class)
            ->assertDontSee('mois de dividendes à distribuer')
            ->viewData('distribution');

        $this->assertSame(0, $distribution['enAttente']);
    }

    public function test_chaque_piece_manquante_mene_a_la_liste_des_memes_dossiers(): void
    {
        $pieces = Livewire::test(TableauDeBord::class)->viewData('piecesManquantes');
        $this->assertNotEmpty($pieces, 'La base de répétition devrait compter des dossiers incomplets.');

        $nombres = array_column($pieces, 'nombre');
        $tries = $nombres;
        rsort($tries);
        $this->assertSame($tries, $nombres, 'Les pièces vont de la plus fréquente à la plus rare.');

        foreach (array_slice($pieces, 0, 3) as $piece) {
            $liste = Livewire::withQueryParams(['completude' => 'manque:' . $piece['colonne'], 'statut' => 'actif'])
                ->test(InvestisseurIndex::class)
                ->viewData('investisseurs');

            $this->assertSame($piece['nombre'], $liste->total(), "Liste filtrée sur {$piece['colonne']}");
        }
    }

    public function test_une_colonne_inconnue_n_est_pas_un_filtre(): void
    {
        $tous = Investisseur::count();

        $liste = Livewire::withQueryParams(['completude' => 'manque:password', 'statut' => 'actif'])
            ->test(InvestisseurIndex::class)
            ->assertSet('filtreCompletude', '')
            ->assertSet('filtreStatut', '')
            ->viewData('investisseurs');

        $this->assertSame($tous, $liste->total());
    }

    private function radiation(string $numero, float $montant, float $verse, bool $annulee = false): Radiation
    {
        $compteId = DB::table('comptes_investissement')->where('statut', 'actif')->value('id');

        $radiation = Radiation::create([
            'compte_id' => $compteId,
            'numero_radiation' => $numero,
            'date_radiation' => now()->toDateString(),
            'nombre_actions_radiees' => (int) round($montant / 25000),
            'prix_unitaire_action' => 25000,
            'montant_total' => $montant,
            'mode_paiement' => 'especes',
            'mode_rachat' => 'apres_delai',
            'annule_le' => $annulee ? now() : null,
        ]);

        if ($verse > 0) {
            DB::table('ecritures_compte_financier')->insert([
                'compte_id' => $compteId,
                'type_ecriture' => 'paiement',
                'montant' => -$verse,
                'solde_apres' => 0,
                'reference_type' => 'radiations',
                'reference_id' => $radiation->id,
                'date_ecriture' => now()->toDateString(),
                'created_at' => now(),
            ]);
        }

        return $radiation;
    }
}
