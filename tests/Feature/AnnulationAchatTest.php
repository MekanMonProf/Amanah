<?php

namespace Tests\Feature;

use App\Models\AchatAction;
use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\User;
use App\Support\Annulation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * L'annulation d'un achat, tant que le mois n'est pas servi.
 *
 * Demandée par les actionnaires : une saisie fautive devait pouvoir se
 * reprendre. Après la distribution, non — le calcul rejoue tout l'historique,
 * et une action retirée après coup fausserait un dividende déjà versé.
 *
 * L'opération n'est pas effacée : elle cesse de compter. Deux choses se
 * vérifient donc à chaque fois — qu'elle disparaît des décomptes, et que le
 * solde revient là où il était, ce qui demande une écriture de compensation
 * puisque le solde se lit sur la dernière ligne et non sur une somme.
 */
class AnnulationAchatTest extends TestCase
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

    public function test_un_achat_annule_cesse_de_compter(): void
    {
        $compte = $this->compte();
        $garde = $this->achat($compte, 10, '2026-11-05');
        $fautif = $this->achat($compte, 4, '2026-11-20');

        $this->assertSame(14, $compte->nombreActions());

        Annulation::achat($fautif, 'Saisi deux fois', $this->personnel()->id);

        $this->assertSame(10, $compte->fresh()->nombreActions());
        $this->assertNotNull($garde->fresh(), "L'achat voisin ne devait pas bouger.");
    }

    public function test_l_achat_annule_reste_en_base_avec_son_motif(): void
    {
        $compte = $this->compte();
        $achat = $this->achat($compte, 4, '2026-11-20');
        $personnel = $this->personnel();

        Annulation::achat($achat, 'Versement jamais reçu', $personnel->id);

        // Introuvable par la voie ordinaire : la portée globale l'écarte.
        $this->assertNull(AchatAction::find($achat->id));

        $relu = AchatAction::avecAnnulees()->find($achat->id);

        $this->assertNotNull($relu, "L'achat a été effacé au lieu d'être annulé.");
        $this->assertSame('Versement jamais reçu', $relu->motif_annulation);
        $this->assertSame($personnel->id, (int) $relu->annule_par);
        $this->assertNotNull($relu->annule_le);
    }

    public function test_le_solde_revient_quand_l_achat_sortait_du_compte(): void
    {
        $compte = $this->compte();
        $this->ecriture($compte, 'versement_complementaire', 200000);

        $soldeAvant = $compte->solde();

        // Un achat payé depuis le solde : l'argent est sorti du compte.
        $achat = $this->achat($compte, 4, '2026-11-20');
        $compte->ajouterEcriture(
            type: 'achat_action',
            montant: -100000,
            dateEcriture: '2026-11-20',
            referenceType: 'achats_actions',
            referenceId: $achat->id,
        );

        $this->assertSame($soldeAvant - 100000, $compte->fresh()->solde());

        Annulation::achat($achat, 'Erreur de saisie', $this->personnel()->id);

        $this->assertSame($soldeAvant, $compte->fresh()->solde(), "Le solde n'est pas revenu à son point de départ.");
    }

    public function test_un_achat_paye_de_l_exterieur_ne_touche_pas_au_solde(): void
    {
        $compte = $this->compte();
        $this->ecriture($compte, 'versement_complementaire', 50000);

        $soldeAvant = $compte->solde();
        $achat = $this->achat($compte, 4, '2026-11-20');

        // Aucune écriture : l'argent n'est jamais passé par le compte.
        Annulation::achat($achat, 'Erreur de saisie', $this->personnel()->id);

        $this->assertSame($soldeAvant, $compte->fresh()->solde());
    }

    public function test_un_mois_deja_servi_ferme_l_annulation(): void
    {
        $compte = $this->compte();
        $achat = $this->achat($compte, 4, '2026-11-20');

        $this->bareme('2026-11-01', $compte->categorie);

        $this->assertFalse($achat->fresh()->peutEtreAnnulee());

        $this->expectException(ValidationException::class);
        Annulation::achat($achat->fresh(), 'Trop tard', $this->personnel()->id);
    }

    public function test_un_bareme_anterieur_ne_ferme_rien(): void
    {
        $compte = $this->compte();
        $achat = $this->achat($compte, 4, '2026-11-20');

        // Octobre ne comptait pas cet achat : le distribuer n'engage rien.
        $this->bareme('2026-10-01', $compte->categorie);

        $this->assertTrue($achat->fresh()->peutEtreAnnulee());
    }

    public function test_un_bareme_d_une_autre_categorie_ne_ferme_rien(): void
    {
        $compte = $this->compte('commercial');
        $achat = $this->achat($compte, 4, '2026-11-20');

        $this->bareme('2026-11-01', 'waqf');

        $this->assertTrue($achat->fresh()->peutEtreAnnulee());
    }

    public function test_un_motif_vide_est_refuse(): void
    {
        $achat = $this->achat($this->compte(), 4, '2026-11-20');

        $this->expectException(ValidationException::class);
        Annulation::achat($achat, '  ', $this->personnel()->id);
    }

    public function test_une_annulation_laisse_une_ligne_au_journal(): void
    {
        $compte = $this->compte();
        $achat = $this->achat($compte, 4, '2026-11-20');

        Annulation::achat($achat, 'Saisi deux fois', $this->personnel()->id);

        $trace = DB::table('audit_logs')
            ->where('entite', 'achat')->where('entite_id', $achat->id)->where('action', 'annulation')
            ->first();

        $this->assertNotNull($trace, "L'annulation n'a rien écrit au journal d'audit.");
        // Décodé : la colonne JSON échappe les accents, et chercher dans la
        // chaîne brute marcherait ici par chance, le motif n'en portant pas.
        $this->assertSame('Saisi deux fois', json_decode($trace->donnees_apres, true)['motif']);
    }

    public function test_un_achat_deja_annule_ne_se_rannule_pas(): void
    {
        $achat = $this->achat($this->compte(), 4, '2026-11-20');
        $personnel = $this->personnel();

        Annulation::achat($achat, 'Premier motif', $personnel->id);

        $this->expectException(ValidationException::class);
        Annulation::achat(AchatAction::avecAnnulees()->find($achat->id), 'Second motif', $personnel->id);
    }

    /**
     * Le piège de la portée globale, découvert en essayant l'écran : le numéro
     * d'un achat se calcule sur max('id'), et un achat annulé écarté de ce
     * calcul fait réattribuer un numéro déjà pris. La contrainte d'unicité
     * rejette alors la saisie suivante.
     */
    public function test_annuler_le_dernier_achat_ne_bloque_pas_le_suivant(): void
    {
        $compte = $this->compte();
        $dernier = $this->achat($compte, 4, '2026-11-20');

        Annulation::achat($dernier, 'Saisi deux fois', $this->personnel()->id);

        // Le numéro suivant doit dépasser celui de l'achat annulé.
        $prochain = AchatAction::withoutGlobalScopes()->max('id') + 1;

        $this->assertGreaterThan(
            $dernier->id,
            $prochain,
            "Le numéro suivant retomberait sur celui d'un achat annulé.",
        );
    }

    public function test_un_numero_porte_par_un_achat_annule_reste_pris(): void
    {
        $compte = $this->compte();
        $achat = $this->achat($compte, 4, '2026-11-20');
        $numero = $achat->numero_achat;

        Annulation::achat($achat, 'Saisi deux fois', $this->personnel()->id);

        // Vu par la voie ordinaire, le numéro semble libre — c'est là le piège.
        $this->assertFalse(AchatAction::where('numero_achat', $numero)->exists());
        $this->assertTrue(
            AchatAction::withoutGlobalScopes()->where('numero_achat', $numero)->exists(),
            'Le numéro doit rester pris : la ligne existe toujours.',
        );
    }

    // ---- Les pièces du décor ----------------------------------------------

    private function compte(string $categorie = 'commercial'): CompteInvestissement
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z94' . random_int(10, 99),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Annulation',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        return CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => $categorie,
            'numero_compte' => 'ANN-' . $investisseur->id,
            'date_ouverture' => '2026-10-01',
        ]);
    }

    private function achat(CompteInvestissement $compte, int $actions, string $date): AchatAction
    {
        return $compte->achats()->create([
            'numero_achat' => 'ACH-ANN' . random_int(1000, 9999),
            'date_achat' => $date,
            'type_achat' => 'rajout',
            'nombre_actions' => $actions,
            'prix_unitaire' => 25000,
            'montant' => 25000 * $actions,
        ]);
    }

    private function ecriture(CompteInvestissement $compte, string $type, float $montant): void
    {
        $compte->ajouterEcriture(type: $type, montant: $montant, dateEcriture: '2026-11-01');
    }

    private function bareme(string $periode, string $categorie): void
    {
        BaremeDividende::create([
            'periode' => $periode,
            'categorie' => $categorie,
            'benefice_par_action' => 1200,
        ]);
    }

    private function personnel(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Annulation',
            'email' => 'annulation.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
