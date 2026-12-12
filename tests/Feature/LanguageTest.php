<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\ScriptText;
use App\Support\StaffApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The language button (English, Bisaya, Filipino) on every page, customer and staff. */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    public function test_every_text_has_a_bisaya_and_a_filipino_translation(): void
    {
        $keys = $this->keysInTheCode();
        $this->assertGreaterThan(800, count($keys), 'The scan found the texts.');

        foreach (['ceb', 'fil'] as $locale) {
            $lines = json_decode(File::get(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $lines, "{$locale}.json has no line for: {$key}");

                preg_match_all('/:([a-z]+)/', $key, $wanted);
                foreach (array_diff($wanted[1], ['count']) as $placeholder) {
                    $this->assertStringContainsString(":{$placeholder}", $lines[$key], "{$locale}.json drops :{$placeholder} in: {$key}");
                }
            }
        }
    }

    public function test_the_script_texts_match_what_app_js_asks_for(): void
    {
        preg_match_all("/(?<![\\w.])t\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", File::get(resource_path('js/app.js')), $calls);

        $this->assertEqualsCanonicalizing(ScriptText::STRINGS, array_values(array_unique($calls[1])));
    }

    public function test_picking_a_language_changes_the_site_and_is_remembered_on_this_phone(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('<html lang="en"', false)->assertSee('Our services')
            ->assertDontSee('id="cooltek-text"', false);

        $this->from(route('home'))->post(route('language.update'), ['locale' => 'ceb'])
            ->assertRedirect(route('home'))
            ->assertCookie(SetLocale::COOKIE, 'ceb');

        $this->withCookie(SetLocale::COOKIE, 'ceb')->get(route('home'))->assertOk()
            ->assertSee('<html lang="ceb"', false)
            ->assertSee('Among mga serbisyo')
            ->assertSee('Lakang :step sa :total', false)
            ->assertDontSee('Our services');

        $this->withCookie(SetLocale::COOKIE, 'fil')->get(route('booking.create'))->assertOk()
            ->assertSee('<html lang="fil"', false)
            ->assertSee('Ano ang kailangan mo?');
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $this->from(route('home'))->post(route('language.update'), ['locale' => 'xx'])
            ->assertSessionHasErrors('locale')
            ->assertCookieMissing(SetLocale::COOKIE);

        $this->withCookie(SetLocale::COOKIE, 'xx')->get(route('home'))->assertSee('<html lang="en"', false);
    }

    public function test_without_a_choice_the_phone_language_is_used(): void
    {
        $this->get(route('home'), ['Accept-Language' => 'fil-PH,fil;q=0.9,en;q=0.5'])
            ->assertSee('<html lang="fil"', false)->assertSee('Aming mga serbisyo');

        $this->get(route('home'), ['Accept-Language' => 'ja-JP'])->assertSee('<html lang="en"', false);
    }

    public function test_a_staff_members_choice_is_saved_on_the_account_and_follows_them(): void
    {
        $tech = User::factory()->create(['contact_number' => '09170000002']);

        $this->actingAs($tech)->from(route('tech.jobs.index'))->post(route('language.update'), ['locale' => 'ceb'])
            ->assertRedirect(route('tech.jobs.index'));
        $this->assertSame('ceb', $tech->fresh()->locale);

        // Another phone: no cookie, but logged in as the same person.
        $this->actingAs($tech->fresh())->get(route('tech.jobs.index'))->assertOk()
            ->assertSee('<html lang="ceb"', false)
            ->assertSee('Akong trabaho');
    }

    public function test_a_language_picked_before_logging_in_becomes_the_accounts(): void
    {
        $tech = User::factory()->create(['contact_number' => '09170000002']);

        $this->withCookie(SetLocale::COOKIE, 'fil')
            ->post('/staff/login', ['contact_number' => '09170000002', 'password' => 'password-1234'])
            ->assertRedirect(route('tech.jobs.index'));

        $this->assertSame('fil', $tech->fresh()->locale);
    }

    public function test_form_errors_and_built_in_rules_come_in_the_chosen_language(): void
    {
        $this->withCookie(SetLocale::COOKIE, 'ceb')->from(route('booking.create'))
            ->post(route('booking.store'), $this->botTrap())
            ->assertSessionHasErrors([
                'services' => 'Pili ug bisan usa ka serbisyo.',
                'full_name' => 'Kinahanglan ang ngalan.',
            ]);
    }

    /**
     * Every text the code asks to translate: __() and trans_choice() in PHP and Blade, the
     * texts app.js gets from the page, and the alarm settings named on the staff screens.
     *
     * @return list<string>
     */
    private function keysInTheCode(): array
    {
        $files = [...File::allFiles(resource_path('views')), ...File::allFiles(app_path())];
        $keys = [];

        foreach ($files as $file) {
            preg_match_all("/(?<![\\w>$])(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $found);

            foreach ($found[1] as $key) {
                $key = str_replace("\\'", "'", $key);

                if (! preg_match('/^[a-z_]+\.[a-z_.]+$/', $key)) {
                    $keys[] = $key;
                }
            }
        }

        return array_values(array_unique([...$keys, ...ScriptText::STRINGS, ...array_values(StaffApp::ALARM_NEEDS)]));
    }
}
