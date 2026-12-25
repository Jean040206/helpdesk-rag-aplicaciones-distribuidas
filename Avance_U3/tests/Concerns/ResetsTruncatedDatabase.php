<?php

namespace Tests\Concerns;

trait ResetsTruncatedDatabase
{
    /**
     * Deja la base de datos vacía después de cada prueba que usa truncamiento,
     * para que las suites con RefreshDatabase no hereden datos residuales.
     */
    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }
}
