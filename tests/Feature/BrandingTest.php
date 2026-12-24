<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product is "GLOBAL CLEAR MISSION" / "الرسالة الواضحة العالمية" with the
 * GCM logo — in the sidebar, the sign-in screens, the tab title and the page
 * loader. The template's own name ("Digitswat") must not show through.
 */
class BrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // the dashboard loads its own page script: these tests are about the layout, not the built assets
        $this->withoutVite();
    }

    private const LOGO = 'assets/img/branding/logo-light.png';

    public function test_the_logo_file_is_shipped(): void
    {
        $this->assertFileExists(public_path(self::LOGO));
    }

    public function test_the_sign_in_page_shows_the_brand_logo_and_loader_and_not_the_template_name(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('GLOBAL CLEAR MISSION', $html);
        $this->assertStringContainsString(self::LOGO, $html);
        $this->assertStringContainsString('id="gcm-page-loader"', $html);
        $this->assertStringNotContainsString('Digitswat', $html);
        $this->assertMatchesRegularExpression('#<title>[^<]*\| GLOBAL CLEAR MISSION</title>#', $html);
    }

    public function test_the_head_carries_the_clients_meta_and_icon_not_the_templates(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('<title>Login | GLOBAL CLEAR MISSION</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="GLOBAL CLEAR MISSION portal:', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow" />', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.asset(self::LOGO).'" />', $html);
        $this->assertStringContainsString(asset('assets/img/favicon/favicon.ico'), $html);
        $this->assertFileExists(public_path('assets/img/favicon/favicon.ico'));
        $this->assertFileEquals(public_path('assets/img/favicon/favicon.ico'), public_path('favicon.ico'));
        // the template's leftovers: its Bootstrap description/keywords and a canonical to the vendor's site
        foreach (['Dashboard for Bootstrap', 'bootstrap 5 dashboard', 'rel="canonical"', 'name="keywords"', 'digitswat', 'Basic - Pages'] as $leftover) {
            $this->assertStringNotContainsStringIgnoringCase($leftover, $html);
        }
    }

    public function test_the_meta_description_follows_the_language(): void
    {
        $html = $this->withSession(['locale' => 'ar'])->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="description" content="بوابة الرسالة الواضحة العالمية', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="ar_SA" />', $html);
    }

    public function test_the_name_follows_the_language_switcher(): void
    {
        $html = $this->withSession(['locale' => 'ar'])->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('الرسالة الواضحة العالمية', $html);
        $this->assertStringNotContainsString('GLOBAL CLEAR MISSION', $html);
    }

    public function test_platform_pages_stay_english_whatever_the_session_language(): void
    {
        $html = $this->withSession(['locale' => 'ar'])->get('/platform/login')->assertOk()->getContent();

        $this->assertStringContainsString('GLOBAL CLEAR MISSION', $html);
        $this->assertStringNotContainsString('الرسالة الواضحة العالمية', $html);
    }

    public function test_the_sidebar_shows_the_brand_after_login(): void
    {
        $this->seed(RoleSeeder::class);
        app()->instance('tenant', Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']));
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $html = $this->actingAs($admin, 'web')->get('/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('gcm-brand-logo', $html);
        $this->assertStringContainsString('GLOBAL CLEAR MISSION', $html);
        $this->assertStringNotContainsString('Digitswat', $html);
    }

    /** On the server the site's folder is a copy of public/, and the designer edits the copy. */
    public function test_an_edit_to_the_designers_css_in_the_sites_own_folder_changes_its_version(): void
    {
        $site = sys_get_temp_dir().'/gcm-site-'.uniqid();
        $css = $site.'/assets/css/gcm_custom.css';
        mkdir(dirname($css), 0777, true);
        $server = ['SCRIPT_FILENAME' => $site.'/index.php'];

        try {
            file_put_contents($css, 'a{}');
            touch($css, 1790000000);
            $this->withServerVariables($server)->get('/login')->assertSee('assets/css/gcm_custom.css?v=1790000000-3', false);

            // an FTP program that keeps the old date: the size still changes it
            file_put_contents($css, 'a{color:red}');
            touch($css, 1790000000);
            clearstatcache();
            $this->withServerVariables($server)->get('/login')->assertSee('assets/css/gcm_custom.css?v=1790000000-12', false);
        } finally {
            unlink($css);
            rmdir($site.'/assets/css');
            rmdir($site.'/assets');
            rmdir($site);
        }
    }

    public function test_the_designers_css_falls_back_to_the_projects_own_file(): void
    {
        $file = public_path('assets/css/gcm_custom.css');

        $this->withServerVariables(['SCRIPT_FILENAME' => sys_get_temp_dir().'/nowhere/index.php'])->get('/login')
            ->assertSee('assets/css/gcm_custom.css?v='.filemtime($file).'-'.filesize($file), false);
    }
}
