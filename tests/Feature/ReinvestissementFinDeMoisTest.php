<?php

namespace Tests\Feature;

use App\Livewire\Dividendes\DividendeCalcul;
use App\Models\AchatAction;
use App\Models\BaremeDividende;
use App\Models\CompteInvestissement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le réinvestissement d'un dividende est daté de la fin du mois qu'il rémunère.
 *
 * Daté du jour de la distribution, il faisait perdre aux actionnaires chaque
 * mois de retard : septembre, octobre, novembre et décembre distribués en
 * janvier, les actions achetées avec le dividende de septembre ne touchaient
 * ni octobre, ni novembre, ni décembre. Le classeur, lui, les datait de la fin
 * du mois — c'est la règle qu'AMANAH reprend.
 */
class ReinvestissementFinDeMoisTest extends TestCase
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
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_les_mois_distribues_en_retard_se_capitalisent_comme_au_classeur(): void
    {
        Carbon::setTestNow('2027-01-01 10:00:00');
        [$septembre, $octobre] = $this->deuxMoisLibres();
        $compte = $this->compteQuiReinvestit($septembre);
        $this->actingAs($this->administrateur());

        $this->distribuer($septembre);

        $reinvestis = $this->reinvestissementsDepuis($compte, $septembre);
        $this->assertNotEmpty($reinvestis, 'Le dividende aurait dû racheter au moins une action.');
        $finSeptembre = $septembre->copy()->endOfMonth()->toDateString();
        foreach ($reinvestis as $achat) {
            $this->assertSame($finSeptembre, $achat->date_achat->toDateString());
            $this->assertSame($finSeptembre, DB::table('ecritures_compte_financier')
                ->where('reference_type', 'achats_actions')->where('reference_id', $achat->id)
                ->value('date_ecriture'));
        }

        $detenuesFinSeptembre = $compte->nombreActionsAu($finSeptembre);
        $this->distribuer($octobre);

        // Les actions rachetées avec septembre touchent octobre.
        $this->assertSame($detenuesFinSeptembre, (int) $compte->dividendes()
            ->where('periode', $octobre->toDateString())->value('nombre_actions'));
        $this->assertSame(
            $octobre->copy()->endOfMonth()->toDateString(),
            $this->reinvestissementsDepuis($compte, $octobre)->first()?->date_achat->toDateString(),
        );
    }

    public function test_un_mois_distribue_avant_sa_fin_garde_la_date_du_jour(): void
    {
        [$septembre] = $this->deuxMoisLibres();
        Carbon::setTestNow($septembre->copy()->addDays(14)->setTime(10, 0));
        $compte = $this->compteQuiReinvestit($septembre);
        $this->actingAs($this->administrateur());

        $this->distribuer($septembre);

        $this->assertSame(
            now()->toDateString(),
            $this->reinvestissementsDepuis($compte, $septembre)->first()?->date_achat->toDateString(),
        );
    }

    /** Les deux mois qui suivent le dernier barème de la base. */
    private function deuxMoisLibres(): array
    {
        $premier = Carbon::parse(BaremeDividende::max('periode'))->addMonthNoOverflow()->startOfMonth();

        return [$premier, $premier->copy()->addMonthNoOverflow()];
    }

    /**
     * Un compte commercial actif qui réinvestit, détient des actions et ne
     * connaît ni radiation ni don sur la période : son nombre d'actions ne
     * bouge que par le réinvestissement.
     */
    private function compteQuiReinvestit(Carbon $periode): CompteInvestissement
    {
        $finDuMois = $periode->copy()->endOfMonth()->toDateString();

        $compte = CompteInvestissement::where('categorie', 'commercial')
            ->where('statut', 'actif')
            ->where('reinvestissement_auto', true)
            ->whereHas('investisseur', fn ($q) => $q->where('statut', '<>', 'decede'))
            ->whereDoesntHave('radiations', fn ($q) => $q->where('date_radiation', '>=', $periode->copy()->subMonth()->toDateString()))
            ->whereDoesntHave('achats', fn ($q) => $q->where('date_achat', '>', $periode->copy()->subDay()->toDateString()))
            ->orderBy('id')
            ->get()
            ->first(fn ($c) => $c->nombreActionsAu($finDuMois) >= 5);

        $this->assertNotNull($compte, 'Aucun compte de répétition ne convient.');

        return $compte;
    }

    private function distribuer(Carbon $periode): void
    {
        // 30 000 CFA par action : chaque compte rachète au moins une action.
        Livewire::test(DividendeCalcul::class)
            ->set('periode', $periode->toDateString())
            ->set('benefice_commercial', 30000)
            ->set('benefice_waqf', 30000)
            ->call('calculerEtDistribuer')
            ->assertHasNoErrors();
    }

    private function reinvestissementsDepuis(CompteInvestissement $compte, Carbon $periode)
    {
        return AchatAction::where('compte_id', $compte->id)
            ->where('type_achat', 'benefice')
            ->where('numero_achat', 'like', 'AUTO-%')
            ->whereDate('date_achat', '>=', $periode->toDateString())
            ->whereDate('date_achat', '<=', $periode->copy()->endOfMonth()->toDateString())
            ->orderBy('id')
            ->get();
    }

    private function administrateur(): User
    {
        return User::create([
            'nom' => 'Essai',
            'prenom' => 'Réinvestissement',
            'email' => 'reinvestissement.fin.de.mois@local.test',
            'password' => Hash::make('quelquechose'),
            'role' => 'administrateur',
            'actif' => true,
            'doit_changer_mot_de_passe' => false,
        ]);
    }
}
