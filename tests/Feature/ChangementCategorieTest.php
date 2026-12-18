<?php

namespace Tests\Feature;

use App\Models\AchatAction;
use App\Models\AuditLog;
use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\User;
use App\Support\ChangementDeCategorie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Le changement de catégorie d'un achat saisi sur le mauvais compte.
 *
 * Demandé après deux achats de novembre 2026 enregistrés en commercial alors
 * qu'ils étaient waqf. L'achat change de compte et garde tout le reste ; il
 * ne le peut que tant qu'aucun dividende n'a été calculé dessus.
 */
class ChangementCategorieTest extends TestCase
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

    public function test_l_achat_passe_sur_le_compte_waqf_qui_est_ouvert_pour_lui(): void
    {
        $commercial = $this->compte('commercial');
        $garde = $this->achat($commercial, 10, '2026-12-02');
        $fautif = $this->achat($commercial, 14, '2026-12-05');

        $destination = ChangementDeCategorie::appliquer($fautif, 'Saisi en commercial au lieu de waqf', $this->personnel()->id);

        $this->assertSame('waqf', $destination->categorie);
        $this->assertSame($commercial->investisseur_id, $destination->investisseur_id);
        $this->assertSame($destination->id, (int) $fautif->fresh()->compte_id);
        $this->assertSame(10, $commercial->fresh()->nombreActions());
        $this->assertSame(14, $destination->fresh()->nombreActions());
        $this->assertSame($fautif->numero_achat, $fautif->fresh()->numero_achat, 'Le numéro devait rester le même.');
        $this->assertNotNull($garde->fresh());

        // Ouvert à la date de l'achat, pas au jour de la correction.
        $this->assertSame('2026-12-05', $destination->fresh()->date_ouverture->toDateString());
    }

    public function test_il_rejoint_un_compte_waqf_existant_et_laisse_une_trace(): void
    {
        $commercial = $this->compte('commercial');
        $waqf = CompteInvestissement::create([
            'investisseur_id' => $commercial->investisseur_id,
            'categorie' => 'waqf',
            'numero_compte' => 'CAT-W-' . $commercial->investisseur_id,
            'date_ouverture' => '2026-01-01',
        ]);
        $this->achat($commercial, 3, '2026-12-01');
        $fautif = $this->achat($commercial, 6, '2026-12-05');

        ChangementDeCategorie::appliquer($fautif, 'Mauvaise catégorie', $this->personnel()->id);

        $this->assertSame($waqf->id, (int) $fautif->fresh()->compte_id);
        $this->assertSame(1, CompteInvestissement::where('investisseur_id', $commercial->investisseur_id)->where('categorie', 'waqf')->count());

        $trace = AuditLog::where('action', 'changement_categorie')->where('entite_id', $fautif->id)->firstOrFail();
        $this->assertSame($commercial->numero_compte, $trace->donnees_avant['compte']);
        $this->assertSame($waqf->numero_compte, $trace->donnees_apres['compte']);
        $this->assertSame('Mauvaise catégorie', $trace->donnees_apres['motif']);
    }

    public function test_un_compte_que_l_erreur_laisse_vide_est_retire(): void
    {
        $commercial = $this->compte('commercial');
        $fautif = $this->achat($commercial, 14, '2026-12-05');

        ChangementDeCategorie::appliquer($fautif, 'Saisi en commercial au lieu de waqf', $this->personnel()->id);

        $this->assertNull(CompteInvestissement::find($commercial->id), 'Le compte vide aurait dû partir.');
    }

    public function test_un_mois_servi_dans_l_une_ou_l_autre_categorie_ferme_le_changement(): void
    {
        foreach (['commercial', 'waqf'] as $categorieServie) {
            $commercial = $this->compte('commercial');
            $fautif = $this->achat($commercial, 4, '2026-12-05');
            $bareme = BaremeDividende::create([
                'periode' => '2026-12-01',
                'categorie' => $categorieServie,
                'benefice_par_action' => 1000,
            ]);

            $this->assertNotNull(ChangementDeCategorie::raisonDuRefus($fautif), "Barème $categorieServie ignoré.");

            try {
                ChangementDeCategorie::appliquer($fautif, 'Mauvaise catégorie', $this->personnel()->id);
                $this->fail('Le changement aurait dû être refusé.');
            } catch (ValidationException) {
                $this->assertSame($commercial->id, (int) $fautif->fresh()->compte_id);
            }

            $bareme->delete();
        }
    }

    public function test_reinvestissement_present_et_achat_sur_solde_restent_ou_ils_sont(): void
    {
        $commercial = $this->compte('commercial');

        $reinvesti = $this->achat($commercial, 2, '2026-12-05', 'benefice');
        $this->assertNotNull(ChangementDeCategorie::raisonDuRefus($reinvesti));

        $surSolde = $this->achat($commercial, 2, '2026-12-06');
        $commercial->ajouterEcriture(type: 'versement_complementaire', montant: 100000, dateEcriture: '2026-12-01');
        $commercial->ajouterEcriture(type: 'achat_action', montant: -50000, dateEcriture: '2026-12-06', referenceType: 'achats_actions', referenceId: $surSolde->id);
        $this->assertNotNull(ChangementDeCategorie::raisonDuRefus($surSolde->fresh()));

        $waqf = $this->compte('waqf');
        $present = $this->achat($waqf, 1, '2026-12-07');
        $present->forceFill(['offert_par_investisseur_id' => $commercial->investisseur_id, 'type_present' => 'honneur', 'present_pour' => 'Essai'])->save();
        $this->assertNotNull(ChangementDeCategorie::raisonDuRefus($present->fresh()));
    }

    public function test_un_motif_est_exige(): void
    {
        $fautif = $this->achat($this->compte('commercial'), 4, '2026-12-05');

        $this->expectException(ValidationException::class);
        ChangementDeCategorie::appliquer($fautif, '  ', $this->personnel()->id);
    }

    public function test_un_numero_repris_du_classeur_suit_sa_categorie(): void
    {
        $commercial = $this->compte('commercial');
        $fautif = $this->achat($commercial, 4, '2026-12-05');
        $numero = 'ACH-CAT' . random_int(1000, 9999);
        $fautif->forceFill(['numero_achat' => $numero . '-C'])->save();

        ChangementDeCategorie::appliquer($fautif, 'Mauvaise catégorie', $this->personnel()->id);

        $this->assertSame($numero . '-W', $fautif->fresh()->numero_achat);
    }

    public function test_l_ecran_de_correction_propose_le_changement(): void
    {
        $commercial = $this->compte('commercial');
        $fautif = $this->achat($commercial, 4, '2026-12-05');

        $this->actingAs($this->personnel())
            ->get(route('achats.modifier', $fautif))
            ->assertOk()
            ->assertSee('Passer cet achat en waqf')
            ->assertSee('Changer de catégorie');
    }

    private function compte(string $categorie): CompteInvestissement
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z95' . random_int(10, 99),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Categorie',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        return CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => $categorie,
            'numero_compte' => 'CAT-' . $investisseur->id,
            'date_ouverture' => '2026-10-01',
        ]);
    }

    private function achat(CompteInvestissement $compte, int $actions, string $date, string $type = 'rajout'): AchatAction
    {
        return $compte->achats()->create([
            'numero_achat' => 'ACH-CAT' . random_int(10000, 99999),
            'date_achat' => $date,
            'type_achat' => $type,
            'nombre_actions' => $actions,
            'prix_unitaire' => 25000,
            'montant' => 25000 * $actions,
        ]);
    }

    private function personnel(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Categorie',
            'email' => 'categorie.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
