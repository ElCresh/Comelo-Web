<?php

namespace Tests\Unit\Sync;

use App\Domain\Sync\OperationApplier;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DataErrorTest extends TestCase
{
    /**
     * @return array<string, array{array{0: string, 1: int|null}, bool}>
     */
    public static function errors(): array
    {
        return [
            'mysql out of range' => [['22003', 1264], true],
            'pgsql out of range' => [['22003', null], true],
            'pgsql nul byte' => [['22021', null], true],
            'pgsql invalid text' => [['22P02', null], true],
            'mysql data too long' => [['22001', 1406], true],
            'mysql deadlock' => [['40001', 1213], false],
            'pgsql deadlock' => [['40P01', null], false],
            'mysql lock wait timeout' => [['HY000', 1205], false],
            'pgsql lock not available' => [['55P03', null], false],
            'unique violation' => [['23000', 1062], false],
        ];
    }

    /**
     * @param  array{0: string, 1: int|null}  $errorInfo
     */
    #[DataProvider('errors')]
    public function test_only_sqlstate_class_22_is_a_data_error(array $errorInfo, bool $expected): void
    {
        $pdo = new PDOException('SQLSTATE['.$errorInfo[0].']');
        $pdo->errorInfo = [$errorInfo[0], $errorInfo[1], 'message'];

        $this->assertSame($expected, OperationApplier::isDataError(new QueryException('testing', 'select 1', [], $pdo)));
    }
}
