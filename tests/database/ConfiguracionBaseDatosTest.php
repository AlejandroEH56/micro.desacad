<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * @internal
 */
final class ConfiguracionBaseDatosTest extends CIUnitTestCase
{
    public function testLasConexionesDeLaAplicacionUsanSqlitePorDefectoEnPruebas(): void
    {
        foreach ([null, 'default', 'tutorias', 'tests'] as $group) {
            $connection = Database::connect($group, false);
            self::assertSame('SQLite3', $connection->DBDriver);
            self::assertSame(':memory:', $connection->getDatabase());
        }
    }
}
