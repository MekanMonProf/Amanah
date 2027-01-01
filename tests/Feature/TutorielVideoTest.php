<?php

namespace Tests\Feature;

use App\Models\ParametreSociete;
use App\Models\User;
use App\Support\Aide;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Le tutoriel vidéo livré avec l'application, sur la page « Mon espace
 * investisseur » du mode d'emploi : deux formats, téléchargeables, et une
 * adresse posée au paramétrage qui passe devant.
 */
class TutorielVideoTest extends TestCase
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

    public function test_les_fichiers_du_tutoriel_sont_livres(): void
    {
        // Sans eux, la page n'afficherait simplement rien : c'est ici qu'on
        // s'aperçoit qu'un fichier a été oublié dans le commit.
        foreach (Aide::TUTORIELS as $nom) {
            foreach (['telephone', 'ordinateur'] as $format) {
                $this->assertFileExists(public_path("videos/{$nom}-{$format}.mp4"));
                $this->assertFileExists(public_path("videos/{$nom}-{$format}.jpg"));
            }
        }
    }

    public function test_un_investisseur_voit_les_deux_versions_et_peut_les_telecharger(): void
    {
        $this->sansAdressePosee();

        $this->actingAs($this->compte('investisseur'))
            ->get(route('aide.sujet', 'portail'))
            ->assertOk()
            ->assertSee('videos/espace-investisseur-telephone.mp4', false)
            ->assertSee('videos/espace-investisseur-ordinateur.mp4', false)
            ->assertSee('version téléphone')
            ->assertSee('version ordinateur')
            // En français, inutile de dire dans quelle langue elle est commentée.
            ->assertDontSee('Cette vidéo est commentée en');
    }

    public function test_une_adresse_posee_au_parametrage_passe_devant(): void
    {
        $parametres = ParametreSociete::actuel();
        $videos = $parametres->videos ?? [];
        // L'écran de paramétrage enregistre l'adresse déjà ramenée à la forme intégrable.
        $videos['portail'] = ['fr' => 'https://www.youtube.com/embed/aqz-KE-bpKQ'];
        $parametres->update(['videos' => $videos]);

        $this->actingAs($this->compte('investisseur'))
            ->get(route('aide.sujet', 'portail'))
            ->assertOk()
            ->assertSee('youtube.com/embed/aqz-KE-bpKQ', false)
            ->assertDontSee('videos/espace-investisseur-telephone.mp4', false);
    }

    public function test_les_autres_pages_n_ont_pas_de_tutoriel_livre(): void
    {
        $this->assertNull(Aide::tutoriel('demarrer'));
        $this->assertNotNull(Aide::tutoriel('portail'));
    }

    private function sansAdressePosee(): void
    {
        $parametres = ParametreSociete::actuel();
        $videos = $parametres->videos ?? [];
        unset($videos['portail']);
        $parametres->update(['videos' => $videos]);
    }

    private function compte(string $role): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => ucfirst($role),
            'email' => "tutoriel.{$role}@local.test",
            'password' => Hash::make('quelquechose'),
            'role' => $role,
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
