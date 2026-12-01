<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Controller\Admin\MaintenanceController;
use DRESearch\Test\Support\Typesense\FakeTypesense;
use PHPUnit\Framework\TestCase;

/** The maintenance page's document counts, read in two calls for every corpus. */
final class MaintenanceSizesTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(\Laminas\Mvc\Controller\AbstractActionController::class)) {
            self::markTestSkipped('Requires Omeka core (Laminas MVC).');
        }
    }

    public function testAnAliasCountsTheCollectionItPointsTo(): void
    {
        $server = new FakeTypesense();
        $server->seed('dre_items_1700000000', [1, 2, 3]);
        $server->seed('dre_items_1600000000', [1]);
        $server->aliases['dre_items_current'] = 'dre_items_1700000000';

        $controller = (new \ReflectionClass(MaintenanceController::class))->newInstanceWithoutConstructor();
        $sizes = (new \ReflectionMethod($controller, 'collectionSizes'))->invoke($controller, $server->client());

        self::assertSame(3, $sizes['dre_items_current']);
        self::assertSame(1, $sizes['dre_items_1600000000'], 'A profile may name a collection directly.');
        self::assertArrayNotHasKey('dre_never_built', $sizes);
    }
}
