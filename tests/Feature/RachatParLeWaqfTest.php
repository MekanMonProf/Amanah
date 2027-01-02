<?php

namespace Tests\Feature;

use App\Models\AchatAction;
use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\ParametreDividende;
use App\Models\Radiation;
use App\Models\User;
use App\Support\Annulation;
use App\Support\ChangementDeCategorie;
use App\Support\RachatParLeWaqf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Règle de gestion du 18/12/2026 : toute action radiée est rachetée par le
 * Waqf Dolel Xamxam, sur son compte waqf, une fois passé le délai pendant
 * lequel l'investisseur sortant touche encore le dividende.
 */
class RachatParLeWaqfTest extends TestCase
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

        ParametreDividende::actuel()->update(['delai_radiation_jours' => 31]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_le_waqf_rachete_les_actions_radiees_sur_son_compte_waqf(): void
    {
        $compte = $this->compteAvecActions(20);
        $waqf = Investisseur::waqfCaritatif()->compteOuCree('waqf');
        $avant = $waqf->nombreActions();

        $radiation = $this->radiation($compte, 8, '2027-03-10');
        $rachat = RachatParLeWaqf::pour($radiation);

        $this->assertNotNull($rachat);
        $this->assertSame($waqf->id, (int) $rachat->compte_id);
        $this->assertSame('rachat', $rachat->type_achat);
        $this->assertSame(8, (int) $rachat->nombre_actions);
        $this->assertSame((float) $radiation->montant_total, (float) $rachat->montant);
        $this->assertSame('RACH-' . $radiation->numero_radiation, $rachat->numero_achat);
        $this->assertSame('2027-04-01', $rachat->date_achat->toDateString(), 'Le rachat doit tomber le 1er du mois suivant la radiation.');
        $this->assertSame($avant + 8, $waqf->fresh()->nombreActions());
        $this->assertSame($rachat->id, $radiation->fresh()->rachat->id);
    }

    public function test_le_rachat_ne_se_cree_qu_une_fois(): void
    {
        $radiation = $this->radiation($this->compteAvecActions(10), 3, '2027-03-10');

        $premier = RachatParLeWaqf::pour($radiation);
        $second = RachatParLeWaqf::pour($radiation);

        $this->assertSame($premier->id, $second->id);
        $this->assertSame(1, AchatAction::withoutGlobalScopes()->where('radiation_id', $radiation->id)->count());
    }

    public function test_le_waqf_ne_se_rachete_pas_a_lui_meme(): void
    {
        $waqf = Investisseur::waqfCaritatif()->compteOuCree('waqf');
        $radiation = $this->radiation($waqf, 1, '2027-03-10');

        $this->assertNull(RachatParLeWaqf::pour($radiation));
    }

    /**
     * Le cœur de la règle de date : l'investisseur sortant et le Waqf se
     * relaient sans se recouvrir. Radié en cours de mois, l'investisseur touche
     * ce mois-là et lui seul ; le Waqf prend la suite au mois suivant.
     *
     * Les fins de mois sont les cas qui cassaient : radiée le 31 janvier, la
     * fenêtre de 31 jours de février (28/02 − 30 jours = 29/01) la comptait
     * une seconde fois pour l'investisseur ; radiée le 31 mars, c'était avril.
     */
    public function test_aucun_mois_n_est_paye_deux_fois_ni_oublie(): void
    {
        foreach ([
            '2027-01-31' => ['2027-01', '2027-02', '2027-03'],
            '2027-01-29' => ['2027-01', '2027-02', '2027-03'],
            '2027-03-31' => ['2027-03', '2027-04', '2027-05'],
            '2027-03-10' => ['2027-03', '2027-04', '2027-05'],
        ] as $dateRadiation => $mois) {
            $compte = $this->compteAvecActions(10);
            $waqf = Investisseur::waqfCaritatif()->compteOuCree('waqf');

            $avant = [];
            foreach ($mois as $m) {
                $avant[$m] = $waqf->nombreActionsAu(Carbon::parse($m . '-01')->endOfMonth()->toDateString());
            }

            $radiation = $this->radiation($compte, 4, $dateRadiation);
            RachatParLeWaqf::pour($radiation);

            foreach ($mois as $i => $m) {
                $periode = Carbon::parse($m . '-01');
                $investisseur = $compte->fresh()->actionsRetenuesPourDividende($periode, 31);
                $leWaqf = $waqf->fresh()->nombreActionsAu($periode->copy()->endOfMonth()->toDateString()) - $avant[$m];

                $this->assertSame(10, $investisseur + $leWaqf, "Radiée le $dateRadiation, en $m les 4 actions sont comptées " . ($investisseur + $leWaqf - 6) . ' fois.');
                // Le mois de la sortie chez l'investisseur, les suivants chez le Waqf.
                $this->assertSame($i === 0 ? 10 : 6, $investisseur, "Radiée le $dateRadiation, l'investisseur en $m.");
            }
        }
    }

    public function test_annuler_la_radiation_annule_son_rachat(): void
    {
        $radiation = $this->radiation($this->compteAvecActions(10), 3, '2027-03-10');
        $rachat = RachatParLeWaqf::pour($radiation);

        Annulation::radiation($radiation->fresh(), 'Saisie en double', $this->personnel()->id);

        $this->assertNull(AchatAction::find($rachat->id), 'Le rachat aurait dû partir avec la radiation.');
        $this->assertNotNull(AchatAction::avecAnnulees()->find($rachat->id)->annule_le);
    }

    public function test_le_rachat_ne_s_annule_pas_seul_ni_ne_change_de_categorie(): void
    {
        $radiation = $this->radiation($this->compteAvecActions(10), 3, '2027-03-10');
        $rachat = RachatParLeWaqf::pour($radiation);

        $this->assertNotNull(ChangementDeCategorie::raisonDuRefus($rachat));

        $this->expectException(ValidationException::class);
        Annulation::achat($rachat, 'Je ne veux pas de ce rachat', $this->personnel()->id);
    }

    public function test_la_fiche_du_waqf_montre_la_provenance_de_chaque_rachat(): void
    {
        $compte = $this->compteAvecActions(10);
        $radiation = $this->radiation($compte, 3, '2027-03-10');
        $rachat = RachatParLeWaqf::pour($radiation);
        $personnel = $this->personnel();
        $provenance = 'Radiation ' . $radiation->numero_radiation . ' — Essai Rachat (' . $compte->numero_compte . ')';

        $this->assertSame($provenance, $rachat->fresh()->provenanceEnFrancais());

        $this->actingAs($personnel)
            ->get(route('investisseurs.show', $rachat->compte->investisseur_id))
            ->assertOk()
            ->assertSee('<option value="rachat">', false)
            ->assertSee($provenance)
            ->assertSee(route('investisseurs.show', $compte->investisseur_id));

        $csv = $this->actingAs($personnel)
            ->get(route('export.achats.csv', ['compte' => $rachat->compte_id, 'type' => 'rachat', 'recherche' => $radiation->numero_radiation]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString($rachat->numero_achat, $csv, 'La recherche par numéro de radiation doit retrouver le rachat.');
        $this->assertStringContainsString($provenance, $csv);
    }

    public function test_l_attestation_d_un_rachat_en_dit_la_provenance(): void
    {
        $compte = $this->compteAvecActions(10);
        $radiation = $this->radiation($compte, 3, '2027-03-10');
        $rachat = RachatParLeWaqf::pour($radiation);

        // Le PDF compresse son texte : on retient les données passées à la vue
        // pour la rendre en HTML et y lire la ligne.
        $donnees = null;
        \Illuminate\Support\Facades\View::composer('pdf.attestation-achat', function ($vue) use (&$donnees) {
            $donnees ??= $vue->getData();
        });

        $this->actingAs($this->personnel())->get(route('achats.attestation', $rachat))->assertOk();

        $html = view('pdf.attestation-achat', $donnees)->render();
        $this->assertStringContainsString('Provenance', $html);
        $this->assertStringContainsString('Radiation ' . $radiation->numero_radiation . ' — Essai Rachat (' . $compte->numero_compte . ')', $html);
    }

    /**
     * L'attestation de radiation annonce le dividende que les actions touchent
     * encore : l'investisseur qui sort ne doit pas l'apprendre par un appel.
     */
    public function test_l_attestation_annonce_le_dernier_dividende(): void
    {
        $compte = $this->compteAvecActions(10);
        $radiation = $this->radiation($compte, 10, '2027-03-15');

        $html = $this->attestationDeRadiation($radiation);
        $this->assertStringContainsString('ouvrent encore droit au dividende de', $html);
        $this->assertStringContainsString('mars 2027', $html);
        $this->assertStringContainsString('puis versé', $html, 'Compte vidé : le dividende lui sera versé.');

        // Une fois mars distribué, l'attestation dit ce qu'il a rapporté.
        $compte->dividendes()->create([
            'periode' => '2027-03-01', 'nombre_actions' => 10, 'benefice_par_action' => 1000,
            'montant_calcule' => 10000, 'statut' => 'credite',
        ]);
        $html = $this->attestationDeRadiation($radiation->fresh());
        $this->assertStringContainsString('a été porté au compte', $html);
        $this->assertStringContainsString('10 000 CFA', $html);

        // Règle de sortie à zéro : les actions ne touchent plus rien, on n'annonce rien.
        ParametreDividende::actuel()->update(['delai_radiation_jours' => 0]);
        $html = $this->attestationDeRadiation($radiation->fresh());
        $this->assertStringNotContainsString('dividende de', $html);
    }

    private function attestationDeRadiation(Radiation $radiation): string
    {
        $donnees = null;
        \Illuminate\Support\Facades\View::composer('pdf.attestation-radiation', function ($vue) use (&$donnees) {
            $donnees = $vue->getData();
        });

        $this->actingAs($this->personnel())->get(route('radiations.attestation', $radiation))->assertOk();

        return view('pdf.attestation-radiation', $donnees)->render();
    }

    public function test_le_filtre_rachat_n_apparait_que_sur_un_compte_qui_en_porte(): void
    {
        $compte = $this->compteAvecActions(10);

        $this->actingAs($this->personnel())
            ->get(route('investisseurs.show', $compte->investisseur_id))
            ->assertOk()
            ->assertDontSee('<option value="rachat">', false);
    }

    public function test_la_fiche_de_la_radiation_montre_son_rachat(): void
    {
        $compte = $this->compteAvecActions(10);
        $radiation = $this->radiation($compte, 3, '2027-03-10');
        $rachat = RachatParLeWaqf::pour($radiation);

        $this->actingAs($this->personnel())
            ->get(route('investisseurs.show', $compte->investisseur_id))
            ->assertOk()
            ->assertSee($rachat->numero_achat);
    }

    public function test_au_jour_de_la_radiation_le_rachat_porte_sa_date(): void
    {
        $radiation = $this->radiation($this->compteAvecActions(10), 3, '2027-03-10', RachatParLeWaqf::JOUR_RADIATION);

        $this->assertSame('2027-03-10', RachatParLeWaqf::pour($radiation)->date_achat->toDateString());
    }

    public function test_au_jour_du_versement_le_rachat_attend_le_capital_entier(): void
    {
        $compte = $this->compteAvecActions(10);
        $radiation = $this->radiation($compte, 4, '2027-03-10', RachatParLeWaqf::JOUR_VERSEMENT);
        $compte->ajouterEcriture(type: 'radiation', montant: 100000, dateEcriture: '2027-03-10', referenceType: 'radiations', referenceId: $radiation->id);

        $this->assertNull(RachatParLeWaqf::pour($radiation), 'Rien de versé : pas encore de rachat.');

        $this->versement($compte, $radiation, 60000, '2027-03-20');
        $this->assertNull(RachatParLeWaqf::pour($radiation), 'Un versement partiel ne suffit pas.');

        $this->versement($compte, $radiation, 40000, '2027-04-05');
        $rachat = RachatParLeWaqf::pour($radiation);

        $this->assertNotNull($rachat);
        $this->assertSame('2027-04-05', $rachat->date_achat->toDateString(), 'Le rachat prend la date du versement qui solde le capital.');
    }

    /**
     * Décision du 02/01/2027 : le rachat se fait au jour du versement, et un
     * paiement immédiat rachète le jour même. Avec la règle de sortie à 0 jour,
     * le Waqf touche le mois de la radiation à la place de l'investisseur ; à
     * 31 jours, le rachat attend le 1er du mois suivant pour ne pas payer ce
     * mois deux fois.
     */
    public function test_au_jour_du_versement_un_paiement_immediat_ne_paie_aucun_mois_deux_fois(): void
    {
        foreach ([31 => '2027-04-01', 0 => '2027-03-10'] as $delai => $dateAttendue) {
            ParametreDividende::actuel()->update(['delai_radiation_jours' => $delai]);

            $compte = $this->compteAvecActions(10);
            $waqf = Investisseur::waqfCaritatif()->compteOuCree('waqf');
            $waqfFinMarsAvant = $waqf->nombreActionsAu('2027-03-31');

            $radiation = $this->radiation($compte, 4, '2027-03-10', RachatParLeWaqf::JOUR_VERSEMENT);
            $compte->ajouterEcriture(type: 'radiation', montant: 100000, dateEcriture: '2027-03-10', referenceType: 'radiations', referenceId: $radiation->id);
            $this->versement($compte, $radiation, 100000, '2027-03-10');

            $rachat = RachatParLeWaqf::pour($radiation);
            $this->assertSame($dateAttendue, $rachat->date_achat->toDateString(), "Règle de sortie à $delai jour(s).");

            $investisseurMars = $compte->fresh()->actionsRetenuesPourDividende(Carbon::parse('2027-03-01'), $delai);
            $waqfMars = $waqf->fresh()->nombreActionsAu('2027-03-31') - $waqfFinMarsAvant;
            $this->assertSame(10, $investisseurMars + $waqfMars, "Mars, règle à $delai jour(s) : les 4 actions comptées une fois.");
            $this->assertSame($delai === 0 ? 4 : 0, $waqfMars, "Mars, règle à $delai jour(s) : part du Waqf.");
        }
    }

    public function test_l_ecran_de_radiation_propose_le_jour_du_versement(): void
    {
        $compte = $this->compteAvecActions(10);
        $this->actingAs($this->personnel());

        \Livewire\Livewire::test(\App\Livewire\Radiations\RadiationCreate::class, ['compte' => $compte])
            ->assertSet('mode_rachat', RachatParLeWaqf::JOUR_VERSEMENT);
    }

    /**
     * Le réinvestissement automatique ne touche pas au capital d'une radiation
     * pas encore versé : il est dû à l'investisseur sortant.
     */
    public function test_le_reinvestissement_ne_rachete_pas_avec_le_capital_non_verse(): void
    {
        $compte = $this->compteAvecActions(10);
        $compte->update(['reinvestissement_auto' => true]);
        $radiation = $this->radiation($compte, 4, '2027-03-10');
        $compte->ajouterEcriture(type: 'radiation', montant: 100000, dateEcriture: '2027-03-10', referenceType: 'radiations', referenceId: $radiation->id);

        $compte->fresh()->tenterReinvestissementAutomatique(dateAchat: '2027-03-31');
        $this->assertSame(6, $compte->fresh()->nombreActions(), 'Les 100 000 CFA dus ne rachètent rien.');
        $this->assertEqualsWithDelta(100000, $compte->fresh()->solde(), 0.01);

        // Un dividende de 30 000 CFA, lui, rachète une action ; la réserve reste intacte.
        $compte->ajouterEcriture(type: 'dividende', montant: 30000, dateEcriture: '2027-03-31');
        $compte->fresh()->tenterReinvestissementAutomatique(dateAchat: '2027-03-31');
        $this->assertSame(7, $compte->fresh()->nombreActions());
        $this->assertEqualsWithDelta(105000, $compte->fresh()->solde(), 0.01);

        // Une fois le capital versé, la réserve tombe.
        $this->versement($compte, $radiation, 100000, '2027-04-02');
        $this->assertEqualsWithDelta(0, $compte->fresh()->capitalDeRadiationNonVerse(), 0.01);
    }

    /** Un compte sorti garde son dernier dividende en argent, à lui verser. */
    public function test_un_compte_sans_action_ne_reinvestit_pas_son_dernier_dividende(): void
    {
        $compte = $this->compteAvecActions(30);
        $compte->update(['reinvestissement_auto' => true]);
        $radiation = $this->radiation($compte, 30, '2027-03-10');
        $compte->ajouterEcriture(type: 'radiation', montant: 750000, dateEcriture: '2027-03-10', referenceType: 'radiations', referenceId: $radiation->id);
        $this->versement($compte, $radiation, 750000, '2027-03-10');

        $compte->ajouterEcriture(type: 'dividende', montant: 30000, dateEcriture: '2027-03-31');
        $compte->fresh()->tenterReinvestissementAutomatique(dateAchat: '2027-03-31');

        $this->assertSame(0, $compte->fresh()->nombreActions(), 'Aucune action rachetée après le départ.');
        $this->assertEqualsWithDelta(30000, $compte->fresh()->solde(), 0.01);
    }

    public function test_le_moment_du_rachat_se_change_tant_que_rien_n_est_servi(): void
    {
        $radiation = $this->radiation($this->compteAvecActions(10), 3, '2027-03-10');
        RachatParLeWaqf::pour($radiation);

        RachatParLeWaqf::changerMode($radiation->fresh(), RachatParLeWaqf::JOUR_RADIATION);
        $this->assertSame('2027-03-10', $radiation->fresh()->rachat->date_achat->toDateString());

        // Rien n'est versé : au jour du versement, le rachat n'a plus lieu d'être.
        RachatParLeWaqf::changerMode($radiation->fresh(), RachatParLeWaqf::JOUR_VERSEMENT);
        $this->assertNull($radiation->fresh()->rachat);

        RachatParLeWaqf::changerMode($radiation->fresh(), RachatParLeWaqf::APRES_DELAI);
        $this->assertSame('2027-04-01', $radiation->fresh()->rachat->date_achat->toDateString());
        $this->assertSame(RachatParLeWaqf::APRES_DELAI, $radiation->fresh()->mode_rachat);
    }

    public function test_un_rachat_dans_un_mois_distribue_au_waqf_est_refuse(): void
    {
        BaremeDividende::create(['periode' => '2027-03-01', 'categorie' => 'waqf', 'benefice_par_action' => 1000]);

        // À la saisie : le jour même tomberait en mars, déjà distribué.
        $this->assertNotNull(RachatParLeWaqf::refusDuMode(RachatParLeWaqf::JOUR_RADIATION, '2027-03-10'));
        $this->assertNull(RachatParLeWaqf::refusDuMode(RachatParLeWaqf::APRES_DELAI, '2027-03-10'), 'Avril reste ouvert.');

        // Après coup : un rachat d'avril servi ne se redate plus.
        BaremeDividende::create(['periode' => '2027-04-01', 'categorie' => 'waqf', 'benefice_par_action' => 1000]);
        $radiation = $this->radiation($this->compteAvecActions(10), 3, '2027-03-10');
        RachatParLeWaqf::pour($radiation);

        $this->expectException(ValidationException::class);
        RachatParLeWaqf::changerMode($radiation->fresh(), RachatParLeWaqf::JOUR_VERSEMENT);
    }

    public function test_les_ecrans_proposent_le_choix(): void
    {
        $compte = $this->compteAvecActions(10);
        $radiation = $this->radiation($compte, 3, '2027-03-10');
        $personnel = $this->personnel();

        $this->actingAs($personnel)->get(route('radiations.creer', $compte))
            ->assertOk()->assertSee('Rachat par le Waqf Dolel Xamxam')->assertSee('Le jour du versement');

        $this->actingAs($personnel)->get(route('radiations.modifier', $radiation))
            ->assertOk()->assertSee('Rachat par le Waqf Dolel Xamxam');
    }

    private function versement(CompteInvestissement $compte, Radiation $radiation, float $montant, string $date): void
    {
        $compte->ajouterEcriture(type: 'paiement', montant: -$montant, dateEcriture: $date, referenceType: 'radiations', referenceId: $radiation->id);
    }

    private function compteAvecActions(int $actions): CompteInvestissement
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z96' . random_int(10, 99),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Rachat',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        $compte = CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => 'commercial',
            'numero_compte' => 'RACH-T-' . $investisseur->id,
            'date_ouverture' => '2026-10-01',
        ]);

        $compte->achats()->create([
            'numero_achat' => 'ACH-RT' . random_int(10000, 99999),
            'date_achat' => '2026-10-01',
            'type_achat' => 'initial',
            'nombre_actions' => $actions,
            'prix_unitaire' => 25000,
            'montant' => 25000 * $actions,
        ]);

        return $compte;
    }

    private function radiation(CompteInvestissement $compte, int $actions, string $date, string $mode = RachatParLeWaqf::APRES_DELAI): Radiation
    {
        return $compte->radiations()->create([
            'numero_radiation' => 'RAD-T' . random_int(10000, 99999),
            'date_radiation' => $date,
            'nombre_actions_radiees' => $actions,
            'prix_unitaire_action' => 25000,
            'montant_total' => 25000 * $actions,
            'mode_rachat' => $mode,
        ]);
    }

    private function personnel(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Rachat',
            'email' => 'rachat.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
