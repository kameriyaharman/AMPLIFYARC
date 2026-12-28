<?php

namespace Tests\Feature;

use App\Services\SiteCopy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteCopyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_data_is_given_only_for_the_right_key(): void
    {
        $this->get('/hooks/copy')->assertNotFound();
        config(['app.copy_key_hash' => hash('sha256', 'right')]);
        $this->get('/hooks/copy')->assertNotFound();
        $this->withToken('wrong')->get('/hooks/copy')->assertNotFound();

        $package = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($package, 'data');
        $this->mock(SiteCopy::class)->shouldReceive('pack')->once()->andReturn($package);
        $this->withToken('right')->get('/hooks/copy')->assertOk();
    }
}
