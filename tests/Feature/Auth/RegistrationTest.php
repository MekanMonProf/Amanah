<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pas d'inscription libre sur AMANAH : les comptes du personnel sont créés par
 * un administrateur, ceux des investisseurs par leur gestionnaire depuis la
 * fiche. Le gabarit Laravel d'origine testait l'inscription ; ces tests
 * vérifient au contraire qu'elle reste fermée.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_d_inscription_n_existe_pas(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_personne_ne_peut_s_inscrire_seul(): void
    {
        $this->post('/register', [
            'nom' => 'Intrus',
            'email' => 'intrus@example.com',
            'password' => 'Mot-de-passe-2027',
            'password_confirmation' => 'Mot-de-passe-2027',
        ]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'intrus@example.com']);
    }
}
