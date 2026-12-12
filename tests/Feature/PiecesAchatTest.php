<?php

namespace Tests\Feature;

use App\Livewire\Achats\AchatModifier;
use App\Models\AchatAction;
use App\Models\CompteInvestissement;
use App\Models\Gestionnaire;
use App\Models\Investisseur;
use App\Models\PieceAchat;
use App\Models\User;
use App\Support\PiecesJointes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plusieurs reçus pour un achat.
 *
 * Une souscription se règle souvent en plusieurs envois, et la colonne unique
 * `photo_facture_path` n'en gardait qu'un. Une ligne par pièce, donc — et le
 * nom d'origine avec, que la colonne ne gardait pas : un reçu se téléchargeait
 * sous son nom de stockage, une suite de caractères tirée au hasard.
 */
class PiecesAchatTest extends TestCase
{
    /** Ce que les composants écrivent survit au rollBack : on l'efface à la main. */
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

        // Le disque privé est détourné : les reçus d'essai n'atterrissent pas
        // dans storage/app/private avec les vrais.
        Storage::fake('local');

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        foreach (['pieces_achat', 'achats_actions', 'comptes_investissement', 'investisseurs', 'users'] as $table) {
            if ($ids = $this->aEffacer[$table] ?? null) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        }

        parent::tearDown();
    }

    public function test_plusieurs_recus_se_joignent_a_un_achat(): void
    {
        $achat = $this->achat();

        PiecesJointes::attacher($achat, [
            UploadedFile::fake()->create('wave-1.pdf', 40),
            UploadedFile::fake()->create('wave-2.pdf', 60),
            UploadedFile::fake()->create('especes.jpg', 15),
        ], null);

        $this->assertSame(3, $achat->pieces()->count());
        $this->assertSame(
            ['wave-1.pdf', 'wave-2.pdf', 'especes.jpg'],
            $achat->pieces()->pluck('nom_fichier')->all(),
        );
    }

    public function test_le_nom_d_origine_est_garde(): void
    {
        $achat = $this->achat();

        $piece = PiecesJointes::attacher($achat, [
            UploadedFile::fake()->create('Reçu Wave 12 mars.pdf', 25),
        ], null)->first();

        $this->assertSame('Reçu Wave 12 mars.pdf', $piece->nom_fichier);
        // Le disque, lui, reçoit un nom tiré au hasard : deux investisseurs
        // envoient volontiers tous les deux un « recu.pdf ».
        $this->assertNotSame('Reçu Wave 12 mars.pdf', basename($piece->fichier_path));
        $this->assertStringStartsWith(PiecesJointes::DOSSIER . '/', $piece->fichier_path);
    }

    public function test_la_taille_est_retenue_pour_etre_annoncee(): void
    {
        $achat = $this->achat();

        $piece = PiecesJointes::attacher($achat, [
            UploadedFile::fake()->create('gros.pdf', 2048),
        ], null)->first();

        $this->assertSame(2048 * 1024, $piece->taille);
        $this->assertStringContainsString('Mo', $piece->tailleLisible());
    }

    public function test_un_chemin_glisse_dans_le_nom_est_retire(): void
    {
        $achat = $this->achat();

        // Un nom de fichier arrive du navigateur : il ne doit pas pouvoir
        // désigner un dossier, ni casser l'en-tête de la réponse.
        $piece = PiecesJointes::attacher($achat, [
            UploadedFile::fake()->create('..\\..\\etc\\"passwd".pdf', 10),
        ], null)->first();

        $this->assertStringNotContainsString('/', $piece->nom_fichier);
        $this->assertStringNotContainsString('\\', $piece->nom_fichier);
        $this->assertStringNotContainsString('"', $piece->nom_fichier);
    }

    public function test_le_fichier_part_avec_la_ligne(): void
    {
        $achat = $this->achat();

        $piece = PiecesJointes::attacher($achat, [
            UploadedFile::fake()->create('a-retirer.pdf', 10),
        ], null)->first();

        Storage::disk('local')->assertExists($piece->fichier_path);

        $chemin = $piece->fichier_path;
        $piece->delete();

        // Sans cela, le disque garderait des pièces que plus rien ne désigne.
        Storage::disk('local')->assertMissing($chemin);
    }

    public function test_les_recus_s_ajoutent_au_lieu_de_se_remplacer(): void
    {
        $achat = $this->achat();
        $personnel = $this->personnel();

        PiecesJointes::attacher($achat, [UploadedFile::fake()->create('premier.pdf', 10)], null);

        Livewire::actingAs($personnel)
            ->test(AchatModifier::class, ['achat' => $achat])
            ->set('factures_upload', [UploadedFile::fake()->create('second.pdf', 10)])
            ->call('enregistrer')
            ->assertHasNoErrors();

        $relu = AchatAction::findOrFail($achat->id);
        $this->aEffacer['pieces_achat'] = $relu->pieces()->pluck('id')->all();

        $this->assertSame(2, $relu->pieces()->count(), "Le nouveau reçu a remplacé l'ancien.");
        $this->assertSame(['premier.pdf', 'second.pdf'], $relu->pieces()->pluck('nom_fichier')->all());
    }

    public function test_un_recu_se_retire_depuis_l_ecran_de_correction(): void
    {
        $achat = $this->achat();
        $personnel = $this->personnel();

        $pieces = PiecesJointes::attacher($achat, [
            UploadedFile::fake()->create('garde.pdf', 10),
            UploadedFile::fake()->create('a-retirer.pdf', 10),
        ], null);

        Livewire::actingAs($personnel)
            ->test(AchatModifier::class, ['achat' => $achat])
            ->call('retirerPiece', $pieces[1]->id);

        $restantes = AchatAction::findOrFail($achat->id)->pieces()->pluck('nom_fichier')->all();

        $this->assertSame(['garde.pdf'], $restantes);
    }

    /**
     * Le point sensible : une pièce se sert par son identifiant, et rien ne
     * doit permettre d'atteindre celle d'un autre achat en changeant le
     * numéro dans l'adresse.
     */
    public function test_on_ne_retire_pas_la_piece_d_un_autre_achat(): void
    {
        $mien = $this->achat();
        $autre = $this->achat();
        $personnel = $this->personnel();

        $convoitee = PiecesJointes::attacher($autre, [
            UploadedFile::fake()->create('pas-la-mienne.pdf', 10),
        ], null)->first();

        $essai = Livewire::actingAs($personnel)->test(AchatModifier::class, ['achat' => $mien]);

        try {
            $essai->call('retirerPiece', $convoitee->id);
            $this->fail("Le composant a accepté de retirer la pièce d'un autre achat.");
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            // La relation borne la recherche à cet achat : la pièce d'un autre
            // n'y est tout simplement pas trouvable.
        }

        $this->assertNotNull(PieceAchat::find($convoitee->id), "La pièce d'un autre achat a été retirée.");
    }

    public function test_une_piece_reste_consultable_sur_un_achat_annule(): void
    {
        $achat = $this->achat();

        $piece = PiecesJointes::attacher($achat, [UploadedFile::fake()->create('recu.pdf', 10)], null)->first();

        \App\Support\Annulation::achat($achat, 'Saisi deux fois', null);

        // La portée globale écarte l'achat annulé des décomptes ; la pièce,
        // elle, doit rester lisible sur la ligne barrée de l'historique.
        $this->assertNotNull($piece->fresh()->achat, "Le reçu d'un achat annulé est devenu orphelin.");
    }

    // ---- Les pièces du décor ----------------------------------------------

    private function achat(): AchatAction
    {
        $investisseur = Investisseur::create([
            'identifiant_externe' => 'Z92' . random_int(100, 999),
            'type_personne' => 'physique',
            'nom' => 'Essai',
            'prenom' => 'Pieces',
            'statut' => 'actif',
            'gestionnaire_id' => Gestionnaire::orderBy('id')->firstOrFail()->id,
        ]);

        $compte = CompteInvestissement::create([
            'investisseur_id' => $investisseur->id,
            'categorie' => 'commercial',
            'numero_compte' => 'PJ-' . $investisseur->id,
            'date_ouverture' => '2026-11-01',
        ]);

        return $compte->achats()->create([
            'numero_achat' => 'ACH-PJ' . random_int(1000, 9999),
            // Décembre : aucun barème, donc l'achat reste annulable.
            'date_achat' => '2026-12-05',
            'type_achat' => 'rajout',
            'nombre_actions' => 2,
            'prix_unitaire' => 25000,
            'montant' => 50000,
        ]);
    }

    private function personnel(): User
    {
        $utilisateur = User::create([
            'nom' => 'Essai',
            'prenom' => 'Pieces',
            'email' => 'pieces.' . random_int(1000, 9999) . '@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);

        $this->aEffacer['users'][] = $utilisateur->id;

        return $utilisateur;
    }
}
