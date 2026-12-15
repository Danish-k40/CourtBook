<?php

namespace Tests\Unit;

use App\Models\Court;
use App\Models\Venue;
use App\Support\PublicId;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PublicIdTest extends TestCase
{
    #[Test]
    public function it_round_trips_and_is_deterministic(): void
    {
        foreach ([1, 2, 21, 999_999, PHP_INT_MAX] as $id) {
            $public = PublicId::encode(Court::class, $id);

            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $public);
            $this->assertSame($public, PublicId::encode(Court::class, $id));
            $this->assertSame($id, PublicId::decode(Court::class, $public));
        }

        $this->assertNotSame(PublicId::encode(Court::class, 1), PublicId::encode(Court::class, 2));
    }

    #[Test]
    public function an_id_only_decodes_as_its_own_type(): void
    {
        $this->assertNotSame(PublicId::encode(Court::class, 1), PublicId::encode(Venue::class, 1));
        $this->assertNull(PublicId::decode(Venue::class, PublicId::encode(Court::class, 1)));
    }

    #[Test]
    public function it_rejects_plain_guessed_and_tampered_values(): void
    {
        $public = PublicId::encode(Court::class, 1);
        $tampered = substr($public, 0, -1).($public[-1] === 'A' ? 'B' : 'A');

        foreach ([1, '1', '', 'not-a-real-id', str_repeat('A', 22), $tampered, null, ['x']] as $value) {
            $this->assertNull(PublicId::decode(Court::class, $value), 'Accepted: '.json_encode($value));
        }
    }

    #[Test]
    public function ids_depend_on_the_app_key(): void
    {
        $before = PublicId::encode(Court::class, 1);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->assertNotSame($before, PublicId::encode(Court::class, 1));
    }
}
