<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/profile');

        $response
            ->assertOk()
            ->assertSeeVolt('profile.update-profile-information-form')
            ->assertSeeVolt('profile.update-password-form')
            ->assertDontSeeVolt('profile.delete-user-form');
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.update-profile-information-form')
            ->set('nom', 'Diop')
            ->set('prenom', 'Awa')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $component
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $user->refresh();

        $this->assertSame('Diop', $user->nom);
        $this->assertSame('Awa', $user->prenom);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $component = Volt::test('profile.update-profile-information-form')
            ->set('nom', 'Diop')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $component
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    /**
     * La suppression de compte par l'intéressé a été retirée : sur cette plateforme
     * un compte est créé par un gestionnaire, et c'est à lui de le désactiver. Le
     * test vérifie que le module ne revient pas par un copier-coller du gabarit.
     */
    public function test_le_compte_ne_peut_pas_etre_supprime_par_son_titulaire(): void
    {
        $this->assertFileDoesNotExist(
            resource_path('views/livewire/profile/delete-user-form.blade.php'),
        );

        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertDontSee(__('Supprimer le compte'));
    }
}
