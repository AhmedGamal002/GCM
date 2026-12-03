<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Acceptance criterion of part 8.6: no real page reads its data from a static JSON file (the Vuexy demo scaffold does
 * `ajax: assetsPath + 'json/…'`). A source scan: every script a real Blade view loads (everything outside the demo
 * folder resources/views/content), every module those scripts import, and the global bundle resources/js — none may
 * point at `json/`. The template's own navbar search in main.js reads a static JSON, but only when a `.search-input`
 * is on the page; no real view or script has one, and this test keeps it that way.
 */
class NoStaticJsonDataTest extends TestCase
{
    private const STATIC_JSON = '/(assetsPath\s*\+\s*[\'"]json\/|[\'"`][^\'"`]*\/json\/[^\'"`]*\.json)/';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = dirname(__DIR__, 2);
    }

    /** @return list<string> the Blade views of the real application (not the template's demo pages) */
    private function realViews(): array
    {
        $views = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root.'/resources/views', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_ends_with($path, '.blade.php') && ! str_contains($path, '/resources/views/content/')) {
                $views[] = $path;
            }
        }

        return $views;
    }

    /** @return list<string> every page script the real views load, with the modules they import (recursively) */
    private function realScripts(): array
    {
        $queue = [];
        foreach ($this->realViews() as $view) {
            preg_match_all('#resources/assets/js/[A-Za-z0-9_./-]+\.js#', file_get_contents($view), $m);
            foreach ($m[0] as $script) {
                $queue[] = $this->root.'/'.$script;
            }
        }

        $seen = [];
        while ($queue) {
            $file = realpath(array_pop($queue));
            if ($file === false || isset($seen[$file])) {
                continue;
            }
            $seen[$file] = true;
            preg_match_all('/import\s+(?:[^\'"]+\s+from\s+)?[\'"](\.{1,2}\/[^\'"]+)[\'"]/', file_get_contents($file), $imports);
            foreach ($imports[1] as $relative) {
                $queue[] = dirname($file).'/'.$relative;
            }
        }

        return array_keys($seen);
    }

    public function test_no_real_page_script_reads_a_static_json_file(): void
    {
        // main.js is the template's core: its static-JSON navbar search is guarded by test_the_templates_navbar_search_stays_off
        $scripts = array_values(array_filter($this->realScripts(), fn (string $file) => basename($file) !== 'main.js'));
        $this->assertGreaterThan(20, count($scripts), 'the scan found the real page scripts');

        $offenders = array_values(array_filter($scripts, fn (string $file) => preg_match(self::STATIC_JSON, file_get_contents($file))));

        $this->assertSame([], $offenders, 'These scripts of real pages read static JSON — read the data from the API instead.');
    }

    public function test_the_global_bundle_reads_no_static_json(): void
    {
        foreach (glob($this->root.'/resources/js/*.js') as $file) {
            $this->assertDoesNotMatchRegularExpression(self::STATIC_JSON, file_get_contents($file), basename($file).' (loaded on every page) reads static JSON');
        }
    }

    public function test_the_templates_navbar_search_stays_off(): void
    {
        // main.js only fetches assets/json/search-*.json when a .search-input exists on the page
        $this->assertStringContainsString("searchInput = $('.search-input')", file_get_contents($this->root.'/resources/assets/js/main.js'));

        foreach ($this->realViews() as $view) {
            $this->assertStringNotContainsString('search-input', file_get_contents($view), basename($view).' would switch on the static-JSON navbar search');
        }
        foreach ($this->realScripts() as $script) {
            if (basename($script) === 'main.js') {
                continue; // the search code itself
            }
            $this->assertStringNotContainsString('search-input', file_get_contents($script), basename($script).' would switch on the static-JSON navbar search');
        }
    }
}
