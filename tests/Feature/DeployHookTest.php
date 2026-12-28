<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeployHookTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_key_is_needed_and_works_once(): void
    {
        $file = storage_path('app/deploy-key');
        @unlink($file);
        $this->post('/hooks/deploy', ['key' => ''])->assertNotFound();

        file_put_contents($file, hash('sha256', 'right')."\n");
        $this->post('/hooks/deploy', ['key' => 'wrong'])->assertNotFound();
        $this->post('/hooks/deploy', ['key' => ['right']])->assertNotFound();
        touch($file, time() - 3600);
        $this->post('/hooks/deploy', ['key' => 'right'])->assertNotFound();
        touch($file);
        $this->post('/hooks/deploy', ['key' => 'right'])->assertOk()->assertJson(['updated' => true]);
        $this->assertFileDoesNotExist($file);
        $this->post('/hooks/deploy', ['key' => 'right'])->assertNotFound();
    }
}
