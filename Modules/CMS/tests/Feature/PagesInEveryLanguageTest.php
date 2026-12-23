<?php

declare(strict_types=1);

use Modules\CMS\Database\Seeders\CMSDatabaseSeeder;
use Modules\CMS\Models\Page;
use Modules\Localization\Models\Locale;

/**
 * CMS pages (the policy pages above all, linked from the footer in every
 * language) open in every language: in English until they're translated,
 * then under their own translated slug.
 */
beforeEach(function (): void {
    foreach (['en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'ru' => 'Русский'] as $code => $name) {
        Locale::query()->create(['code' => $code, 'name' => $name, 'native_name' => $name, 'is_default' => $code === 'en', 'is_active' => true, 'sort_order' => 1]);
    }

    // The live pages: English only.
    $this->seed(CMSDatabaseSeeder::class);
});

/** The page's <h1>, marked as $lang text when given, unmarked otherwise. */
function pageHeading(string $title, ?string $lang = null): string
{
    $attribute = $lang !== null ? '\s+lang="'.$lang.'"' : '';

    return '#<h1'.$attribute.'\s*>'.preg_quote($title, '#').'</h1>#u';
}

dataset('policy pages', [
    'privacy' => ['privacy-policy', 'Privacy Policy'],
    'terms' => ['terms-conditions', 'Terms &amp; Conditions'],
    'cancellation' => ['cancellation-policy', 'Cancellation Policy'],
]);

it('opens a policy page in every language, in English until it is translated', function (string $slug, string $title): void {
    foreach (['de', 'fr', 'ru'] as $locale) {
        $this->get("/{$locale}/{$slug}")
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertSee('<link rel="canonical" href="'.url("/{$locale}/{$slug}").'">', false);

        expect($this->get("/{$locale}/{$slug}")->getContent())->toMatch(pageHeading($title, 'en'));
    }

    expect($this->get("/en/{$slug}")->assertOk()->getContent())->toMatch(pageHeading($title));
})->with('policy pages');

it('links every language version of a policy page with hreflang and the language switcher', function (): void {
    $html = $this->get('/ru/privacy-policy')->assertOk()->getContent();

    foreach (['en', 'de', 'fr', 'ru'] as $locale) {
        expect($html)
            ->toContain('<link rel="alternate" hreflang="'.$locale.'" href="'.url("/{$locale}/privacy-policy").'">')
            ->toContain('href="'.url("/{$locale}/privacy-policy").'" hreflang="'.$locale.'"');
    }
});

it('lists the policy pages in sitemap.xml in every language', function (string $slug): void {
    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

    foreach (['en', 'de', 'fr', 'ru'] as $locale) {
        expect($xml)
            ->toContain('<loc>'.url("/{$locale}/{$slug}").'</loc>')
            ->toContain('hreflang="'.$locale.'" href="'.url("/{$locale}/{$slug}").'"');
    }
})->with('policy pages');

it('moves a page on to its own slug once it is translated', function (): void {
    $page = Page::query()->where('title->en', 'Privacy Policy')->firstOrFail();
    $page->setTranslation('title', 'ru', 'Политика конфиденциальности');
    $page->setTranslation('content', 'ru', '<p>Мы уважаем вашу конфиденциальность.</p>');
    $page->save();

    $russianSlug = $page->fresh()->slugFor('ru');
    expect($russianSlug)->not->toBe('privacy-policy');

    $this->get("/ru/{$russianSlug}")
        ->assertOk()
        ->assertSee('Мы уважаем вашу конфиденциальность.');

    expect($this->get("/ru/{$russianSlug}")->getContent())
        ->toMatch(pageHeading('Политика конфиденциальности'))
        // Nothing marked as English (hreflang="en" links aside).
        ->not->toMatch('#\slang="en"#');

    // The English slug the footer links to still works.
    $this->get('/ru/privacy-policy')->assertMovedPermanently()->assertRedirect("/ru/{$russianSlug}");

    // Other languages keep the English page.
    expect($this->get('/de/privacy-policy')->assertOk()->getContent())->toMatch(pageHeading('Privacy Policy', 'en'));

    expect($this->get('/sitemap.xml')->getContent())
        ->toContain('<loc>'.url("/ru/{$russianSlug}").'</loc>')
        ->not->toContain('<loc>'.url('/ru/privacy-policy').'</loc>')
        ->toContain('<loc>'.url('/de/privacy-policy').'</loc>');
});

it('still answers 404 for an unpublished page or a slug that never existed, in every language', function (): void {
    Page::query()->where('title->en', 'Cancellation Policy')->update(['is_published' => false]);

    foreach (['en', 'ru'] as $locale) {
        $this->get("/{$locale}/cancellation-policy")->assertNotFound();
        $this->get("/{$locale}/no-such-page")->assertNotFound();
    }

    expect($this->get('/sitemap.xml')->getContent())->not->toContain('cancellation-policy');
});
