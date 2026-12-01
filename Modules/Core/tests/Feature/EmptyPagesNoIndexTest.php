<?php

declare(strict_types=1);

use Modules\CMS\Models\BlogPost;
use Modules\CMS\Models\Page;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleCategory;
use Modules\Localization\Models\Locale;
use Modules\Package\Models\Package;
use Modules\Package\Models\ProductCategory;

/**
 * Listing pages with nothing on them are noindex (Search Console reports
 * them as soft 404s otherwise) and left out of sitemap.xml; with content
 * they're indexed as usual. And the sitemap lists no URL that 404s or
 * redirects.
 */
const EMPTY_PAGE_NOINDEX_META = '<meta name="robots" content="noindex, follow">';
const EMPTY_PAGE_INDEX_META = '<meta name="robots" content="index, follow, max-image-preview:large">';

beforeEach(function (): void {
    Locale::query()->create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_default' => true, 'is_active' => true, 'sort_order' => 1]);
    Locale::query()->create(['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'is_default' => false, 'is_active' => true, 'sort_order' => 2]);

    // The migration created the default categories before any locale
    // existed in this test database, so they have no slugs yet.
    ProductCategory::query()->get()->each->syncSlugs();

    $this->tukTukLine = ProductCategory::query()->where('name->en', 'Tuk Tuk Rental')->firstOrFail();
    $this->rentLine = ProductCategory::query()->where('name->en', 'Vehicle Rent')->firstOrFail();
});

function sitemapXml(): string
{
    return test()->get('/sitemap.xml')->assertOk()->getContent();
}

describe('the blog', function (): void {
    it('is noindex and left out of the sitemap while it has no posts', function (): void {
        // Not published yet: still nothing to show.
        BlogPost::factory()->create(['is_published' => false]);
        BlogPost::factory()->create(['published_at' => now()->addWeek()]);

        $this->get('/en/blog')->assertOk()->assertSee(EMPTY_PAGE_NOINDEX_META, false)->assertDontSee(EMPTY_PAGE_INDEX_META, false);

        expect(sitemapXml())->not->toContain('/en/blog<')->not->toContain('/de/blog<');
    });

    it('is indexed and in the sitemap once it has a post', function (): void {
        BlogPost::factory()->create(['title' => ['en' => 'Best beaches near Negombo']]);

        $this->get('/en/blog')->assertOk()->assertSee(EMPTY_PAGE_INDEX_META, false)->assertDontSee(EMPTY_PAGE_NOINDEX_META, false);

        expect(sitemapXml())->toContain('/en/blog</loc>')->toContain('/de/blog</loc>');
    });

    it('is noindex past its last page', function (): void {
        BlogPost::factory()->create();

        $this->get('/en/blog?page=5')->assertOk()->assertSee(EMPTY_PAGE_NOINDEX_META, false);
    });
});

describe('package category pages', function (): void {
    it('is noindex and left out of the sitemap with no packages on show', function (): void {
        // Only an expired and a hidden package: nothing on show.
        Package::factory()->create(['name' => ['en' => 'Last Season'], 'product_category_id' => $this->rentLine->id, 'valid_until' => now()->subMonth()]);
        Package::factory()->create(['name' => ['en' => 'Coming Soon'], 'product_category_id' => $this->rentLine->id, 'is_active' => false]);

        $this->get('/en/packages/category/vehicle-rent')
            ->assertOk()
            ->assertSee(EMPTY_PAGE_NOINDEX_META, false)
            ->assertDontSee(EMPTY_PAGE_INDEX_META, false);

        expect(sitemapXml())->not->toContain('/packages/category/vehicle-rent');
    });

    it('is indexed and in the sitemap with packages on show', function (): void {
        Package::factory()->create(['name' => ['en' => 'Island Explorer'], 'product_category_id' => $this->tukTukLine->id]);

        $this->get('/en/packages/category/tuk-tuk-rental')
            ->assertOk()
            ->assertSee(EMPTY_PAGE_INDEX_META, false)
            ->assertDontSee(EMPTY_PAGE_NOINDEX_META, false);

        expect(sitemapXml())->toContain('/en/packages/category/tuk-tuk-rental</loc>');
    });
});

it('lists no URL in sitemap.xml that 404s, redirects or is noindex', function (): void {
    // Pages that are on show…
    Package::factory()->create(['name' => ['en' => 'Island Explorer', 'de' => 'Inselentdecker'], 'product_category_id' => $this->tukTukLine->id]);
    Vehicle::factory()->create(['name' => ['en' => 'Red Rocket', 'de' => 'Rote Rakete']]);
    Vehicle::factory()->stay()->create(['name' => ['en' => 'Sunset Cabana']]);
    BlogPost::factory()->create(['title' => ['en' => 'Best beaches near Negombo']]);
    Page::factory()->create(['title' => ['en' => 'About us']]);

    // …and every kind of page that isn't.
    Package::factory()->create(['name' => ['en' => 'Hidden Package'], 'product_category_id' => $this->tukTukLine->id, 'is_active' => false]);
    Package::factory()->create(['name' => ['en' => 'Expired Package'], 'product_category_id' => $this->tukTukLine->id, 'valid_until' => now()->subDay()]);
    Package::factory()->create(['name' => ['en' => 'Deleted Package'], 'product_category_id' => $this->tukTukLine->id])->delete();
    ProductCategory::query()->where('name->en', 'Stays')->firstOrFail()->update(['is_active' => false]);
    Vehicle::factory()->retired()->create(['name' => ['en' => 'Old Banger']]);
    $this->tukTukLine->update(['unlimited_units' => true]);
    Vehicle::factory()->create([
        'name' => ['en' => 'Partner Tuk Tuk'],
        'category_id' => VehicleCategory::factory()->create(['product_category_id' => $this->tukTukLine->id])->id,
    ]);
    BlogPost::factory()->create(['title' => ['en' => 'Draft post'], 'is_published' => false]);
    Page::factory()->create(['title' => ['en' => 'Unpublished page'], 'is_published' => false]);
    // CMS pages whose slug a fixed route answers instead (one of them a redirect).
    Page::factory()->create(['title' => ['en' => 'Contact']]);
    Page::factory()->create(['title' => ['en' => 'Tuk Tuks']]);

    $xml = sitemapXml();
    preg_match_all('#<loc>([^<]+)</loc>|href="([^"]+)"#', $xml, $matches);
    $urls = array_values(array_unique(array_filter([...$matches[1], ...$matches[2]])));

    expect($urls)->toContain(url('/en/packages/island-explorer'))
        ->toContain(url('/de/tuk-tuks/rote-rakete'))
        ->toContain(url('/en/about-us'))
        ->not->toContain(url('/en/tuk-tuks'))
        ->not->toContain(url('/en/tuk-tuks/partner-tuk-tuk'))
        ->not->toContain(url('/en/tuk-tuks/old-banger'))
        ->not->toContain(url('/en/packages/hidden-package'))
        ->not->toContain(url('/en/packages/expired-package'))
        ->not->toContain(url('/en/packages/deleted-package'));

    foreach ($urls as $url) {
        $path = parse_url($url, PHP_URL_PATH);
        $response = $this->get($path);

        $this->assertSame(200, $response->getStatusCode(), "{$path} in the sitemap answers {$response->getStatusCode()}");
        $this->assertStringNotContainsString('noindex', (string) $response->getContent(), "{$path} in the sitemap is noindex");
    }
});
