<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Tests\Unit;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;
use Ruvelo\QueryCache\Support\Packer;
use stdClass;

final class PackerTest extends TestCase
{
    public function test_rows_come_back_as_they_went_in(): void
    {
        $rows = [
            (object) ['id' => 1, 'title' => 'A', 'score' => 1.5, 'deleted_at' => null, 'flag' => true],
            (object) ['id' => 2, 'title' => 'B', 'score' => 0.0, 'deleted_at' => '2026-01-01 00:00:00', 'flag' => false],
        ];

        $this->assertEquals($rows, Packer::unpack(Packer::pack($rows)));
        $this->assertContainsOnlyInstancesOf(stdClass::class, Packer::unpack(Packer::pack($rows)));
    }

    public function test_collections_arrays_and_scalars(): void
    {
        $values = [
            new Collection(['a' => (object) ['x' => 1], 'b' => [1, 2, (object) []]]),
            ['keyed' => ['nested' => [true, null, 'text']], 7 => 'seven'],
            [],
            (object) [],
            'plain',
            42,
            null,
            false,
        ];

        foreach ($values as $value) {
            $this->assertEquals($value, Packer::unpack(Packer::pack($value)));
        }

        $this->assertInstanceOf(Collection::class, Packer::unpack(Packer::pack(new Collection)));
        $this->assertIsArray(Packer::unpack(Packer::pack(['a' => 1])));
        $this->assertInstanceOf(stdClass::class, Packer::unpack(Packer::pack((object) ['a' => 1])));
    }

    public function test_packed_values_hold_no_objects(): void
    {
        $packed = Packer::pack(new Collection([(object) ['id' => 1, 'tags' => [(object) ['n' => 'x']]]]));
        $serialized = serialize($packed);

        $this->assertStringNotContainsString('O:', $serialized);
        $this->assertEquals($packed, unserialize($serialized, ['allowed_classes' => false]));
    }

    public function test_objects_other_than_rows_are_not_packable(): void
    {
        $this->assertTrue(Packer::packable([(object) ['a' => 1], new Collection([1])]));
        $this->assertFalse(Packer::packable(Carbon::now()));
        $this->assertFalse(Packer::packable([(object) ['when' => Carbon::now()]]));
        $this->assertFalse(Packer::packable(fopen('php://memory', 'r')));
    }
}
