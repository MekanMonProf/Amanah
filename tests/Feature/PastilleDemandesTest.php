<?php

namespace Tests\Feature;

use App\Models\DemandeAcces;
use App\Models\DemandeSupport;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Les pastilles qui signalent ce qui attend quelqu'un.
 *
 * Un investisseur qui ne parvient plus à se connecter dépose une demande, et
 * attend. Elle ne se voyait qu'au tableau de bord, pour qui pensait à y
 * passer : rien ne la portait jusqu'au menu. Même chose pour une question de
 * support, enfouie trois clics plus loin dans le paramétrage.
 *
 * Le mécanisme existait déjà, posé pour les documents officiels. Il ne
 * manquait que de s'en servir — et de respecter, pour un gestionnaire, la
 * limite de son portefeuille.
 */
class PastilleDemandesTest extends TestCase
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

    public function test_une_demande_en_attente_fait_apparaitre_la_pastille(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        $avant = $this->pastille('Investisseurs', $administrateur);

        DemandeAcces::deposer($this->investisseur(), '771112233');

        $this->assertSame($avant + 1, $this->pastille('Investisseurs', $administrateur));
    }

    public function test_une_demande_traitee_ne_compte_plus(): void
    {
        $administrateur = $this->utilisateur('administrateur');
        $investisseur = $this->investisseur();

        DemandeAcces::deposer($investisseur, '771112233');
        $avec = $this->pastille('Investisseurs', $administrateur);

        DemandeAcces::clore($investisseur, $administrateur->id);

        $this->assertSame($avec - 1, $this->pastille('Investisseurs', $administrateur));
    }

    /**
     * Le point sensible : un gestionnaire ne doit pas compter les demandes
     * d'un portefeuille qui n'est pas le sien, sans quoi la pastille
     * annoncerait un travail qu'il ne peut pas voir.
     */
    public function test_un_gestionnaire_ne_compte_que_son_portefeuille(): void
    {
        $utilisateur = $this->utilisateur('gestionnaire');
        $sien = Gestionnaire::create(['user_id' => $utilisateur->id, 'actif' => true]);

        $avant = $this->pastille('Investisseurs', $utilisateur->fresh());

        // Une demande chez quelqu'un d'autre : invisible pour lui.
        DemandeAcces::deposer($this->investisseur(), '771112233');

        $this->assertSame($avant, $this->pastille('Investisseurs', $utilisateur->fresh()));

        // Une demande dans son portefeuille : elle compte.
        DemandeAcces::deposer($this->investisseur($sien->id), '771445566');

        $this->assertSame($avant + 1, $this->pastille('Investisseurs', $utilisateur->fresh()));
    }

    public function test_une_question_de_support_ouverte_se_signale(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        $avant = $this->pastille('Paramétrage', $administrateur);

        $this->demandeSupport($administrateur, 'nouvelle');

        $this->assertSame($avant + 1, $this->pastille('Paramétrage', $administrateur));
    }

    public function test_une_question_traitee_ne_se_signale_plus(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        $avant = $this->pastille('Paramétrage', $administrateur);

        // « en_cours » attend encore quelqu'un ; « traitee » non.
        $this->demandeSupport($administrateur, 'en_cours');
        $this->assertSame($avant + 1, $this->pastille('Paramétrage', $administrateur));

        $this->demandeSupport($administrateur, 'traitee');
        $this->assertSame($avant + 1, $this->pastille('Paramétrage', $administrateur));
    }

    public function test_la_liste_propose_d_afficher_les_demandes(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        DemandeAcces::deposer($this->investisseur(), '771112233');

        $this->actingAs($administrateur)
            ->get(route('investisseurs.index'))
            ->assertOk()
            ->assertSee('attendent un nouvel accès')
            ->assertSee('Les afficher');
    }

    public function test_le_bandeau_disparait_une_fois_le_filtre_pose(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        DemandeAcces::deposer($this->investisseur(), '771112233');

        // Le filtre posé, le bandeau n'a plus rien à proposer.
        $this->actingAs($administrateur)
            ->get(route('investisseurs.index', ['acces' => 'demande']))
            ->assertOk()
            ->assertDontSee('Les afficher');
    }

    /**
     * Le reproche fait à la première version : la pastille annonçait un
     * travail sans dire où il était. Six onglets au paramétrage, et aucun ne
     * portait le chiffre.
     */
    public function test_la_pastille_du_parametrage_mene_a_l_onglet_qui_la_porte(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        foreach (Navigation::groupes($administrateur) as $groupe) {
            foreach ($groupe['entrees'] as $entree) {
                if ($entree['libelle'] === 'Paramétrage') {
                    $this->assertSame(['onglet' => 'aide'], $entree['parametres'] ?? []);

                    return;
                }
            }
        }

        $this->fail("L'entrée « Paramétrage » est absente du menu.");
    }

    public function test_l_onglet_aide_porte_le_meme_chiffre(): void
    {
        $administrateur = $this->utilisateur('administrateur');

        $this->demandeSupport($administrateur, 'nouvelle');
        $attendu = DemandeSupport::where('statut', '!=', 'traitee')->count();

        $this->actingAs($administrateur)
            ->get(route('parametrage.index', ['onglet' => 'aide']))
            ->assertOk()
            ->assertSee(__(':nombre demande(s) de support à traiter', ['nombre' => $attendu]));
    }

    // ---- Les pièces du décor ----------------------------------------------

    /** Le nombre que la barre latérale afficherait sur cette entrée. */
    private function pastille(string $libelle, User $utilisateur): int
    {
        foreach (Navigation::groupes($utilisateur) as $groupe) {
            foreach ($groupe['entrees'] as $entree) {
                if ($entree['libelle'] === $libelle) {
                    return (int) ($entree['pastille'] ?? 0);
                }
            }
        }

        $this->fail("L'entrée « {$libelle} » est absente du menu de ce rôle.");
    }

    private function investisseur(?int $gestionnaireId = null): Investisseur
    {
        return Investisseur::create([
            'identifiant_externe' => 'Z91' . random_int(100, 999),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Pastille',
            'statut' => 'actif',
            'gestionnaire_id' => $gestionnaireId ?? Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);
    }

    private function demandeSupport(User $auteur, string $statut): DemandeSupport
    {
        return DemandeSupport::create([
            'user_id' => $auteur->id,
            'categorie' => array_key_first(DemandeSupport::CATEGORIES),
            'sujet' => 'Essai de pastille',
            'role' => $auteur->role,
            'message' => "Une question qui attend quelqu'un.",
            'statut' => $statut,
        ]);
    }

    private function utilisateur(string $role): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Pastille',
            'email' => 'pastille.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => $role,
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
