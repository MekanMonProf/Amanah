<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** La seule base qu'un test a le droit de vider et de reconstruire. */
    public const BASE_JETABLE = 'amanah_tests';

    /**
     * Garde-fou avant RefreshDatabase, qui supprime toutes les tables de la base
     * par défaut. Si phpunit.xml était contourné, il viderait la base de
     * démonstration ou une copie de production : on refuse plutôt que de le
     * découvrir après coup.
     */
    protected function setUpTraits()
    {
        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            $base = config('database.connections.' . config('database.default') . '.database');

            if ($base !== self::BASE_JETABLE) {
                throw new \RuntimeException("Refus de reconstruire la base « {$base} » : seule " . self::BASE_JETABLE . ' peut l\'être.');
            }
        }

        return parent::setUpTraits();
    }
}
