<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The optional extras script that is kept out of Git (config cooltek.extras_script). */
class SiteExtrasTest extends TestCase
{
    use RefreshDatabase;

    private string $script;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();

        // A name of its own, so a real public/extras.js is never touched.
        $this->script = 'extras-test-'.Str::lower(Str::random(10)).'.js';
        config(['cooltek.extras_script' => $this->script]);
    }

    protected function tearDown(): void
    {
        File::delete(public_path($this->script));

        parent::tearDown();
    }

    public function test_customer_pages_load_the_script_only_when_the_file_exists(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee($this->script);

        File::put(public_path($this->script), '// test');

        $this->get(route('home'))->assertOk()->assertSee('<script src="'.asset($this->script).'?v=', false);
    }

    public function test_staff_pages_load_the_script_too_only_when_the_file_exists(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.today'))->assertOk()->assertDontSee($this->script);

        File::put(public_path($this->script), '// test');

        $this->get(route('admin.today'))->assertOk()->assertSee('<script src="'.asset($this->script).'?v=', false);
    }
}
