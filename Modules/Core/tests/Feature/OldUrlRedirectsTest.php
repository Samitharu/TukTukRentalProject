<?php

declare(strict_types=1);

use Modules\Fleet\Models\Vehicle;
use Modules\Localization\Models\Locale;
use Modules\Package\Models\Package;
use Modules\Package\Models\ProductCategory;

/**
 * Old URLs Search Console still reports (numeric IDs from before slugs,
 * removed categories and packages) answer with a 301 to the page that
 * replaces them, in the same language, instead of a 404.
 */
beforeEach(function (): void {
    Locale::query()->create(['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_default' => true, 'is_active' => true, 'sort_order' => 1]);
    Locale::query()->create(['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'is_default' => false, 'is_active' => true, 'sort_order' => 2]);
    Locale::query()->create(['code' => 'ru', 'name' => 'Russian', 'native_name' => 'Русский', 'is_default' => false, 'is_active' => true, 'sort_order' => 3]);

    // The migration created the default categories before any locale
    // existed in this test database, so they have no slugs yet.
    ProductCategory::query()->get()->each->syncSlugs();

    $this->tukTukLine = ProductCategory::query()->where('name->en', 'Tuk Tuk Rental')->firstOrFail();
    $this->rentLine = ProductCategory::query()->where('name->en', 'Vehicle Rent')->firstOrFail();

    $this->explorer = Package::factory()->create([
        'name' => ['en' => 'Island Explorer', 'de' => 'Inselentdecker', 'ru' => 'Остров'],
        'product_category_id' => $this->tukTukLine->id,
    ]);
});

describe('numeric package IDs', function (): void {
    it('sends a package ID to that package\'s page, keeping the language', function (): void {
        $this->get('/en/packages/'.$this->explorer->id)
            ->assertMovedPermanently()
            ->assertRedirect('/en/packages/island-explorer');

        $this->get('/de/packages/'.$this->explorer->id)
            ->assertMovedPermanently()
            ->assertRedirect('/de/packages/inselentdecker');

        $this->get('/ru/packages/'.$this->explorer->id)
            ->assertMovedPermanently()
            ->assertRedirect('/ru/packages/'.$this->explorer->slugFor('ru'));
    });

    it('sends the ID of a package with no page any more to the packages list', function (): void {
        $hidden = Package::factory()->create(['name' => ['en' => 'Old Hidden'], 'product_category_id' => $this->tukTukLine->id, 'is_active' => false]);
        $deleted = Package::factory()->create(['name' => ['en' => 'Old Deleted'], 'product_category_id' => $this->tukTukLine->id]);
        $deleted->delete();

        foreach ([$hidden->id, $deleted->id, 99999] as $id) {
            $this->get('/en/packages/'.$id)->assertMovedPermanently()->assertRedirect('/en/packages');
            $this->get('/de/packages/'.$id)->assertMovedPermanently()->assertRedirect('/de/packages');
        }
    });

    it('sends the ID of a package not translated into that language to that language\'s list', function (): void {
        $englishOnly = Package::factory()->create(['name' => ['en' => 'Sunrise Ride'], 'product_category_id' => $this->tukTukLine->id]);

        $this->get('/de/packages/'.$englishOnly->id)->assertMovedPermanently()->assertRedirect('/de/packages');
    });

    it('still opens a package whose own slug is a number', function (): void {
        Package::factory()->create(['name' => ['en' => '2026'], 'product_category_id' => $this->tukTukLine->id]);

        $this->get('/en/packages/2026')->assertOk();
    });
});

describe('numeric tuk tuk IDs', function (): void {
    it('sends a tuk tuk ID to its page, keeping the language', function (): void {
        $tukTuk = Vehicle::factory()->create(['name' => ['en' => 'Red Rocket', 'de' => 'Rote Rakete']]);

        $this->get('/en/tuk-tuks/'.$tukTuk->id)
            ->assertMovedPermanently()
            ->assertRedirect('/en/tuk-tuks/red-rocket');

        $this->get('/de/tuk-tuks/'.$tukTuk->id)
            ->assertMovedPermanently()
            ->assertRedirect('/de/tuk-tuks/rote-rakete');
    });

    it('sends a stay\'s ID to its stay page', function (): void {
        $cabana = Vehicle::factory()->stay()->create(['name' => ['en' => 'Sunset Cabana']]);

        $this->get('/en/tuk-tuks/'.$cabana->id)->assertMovedPermanently()->assertRedirect('/en/stays/sunset-cabana');
    });

    it('sends the ID of a tuk tuk with no page straight to where the tuk tuks list leads', function (): void {
        $retired = Vehicle::factory()->retired()->create(['name' => ['en' => 'Old Banger']]);
        $deleted = Vehicle::factory()->create(['name' => ['en' => 'Scrapped']]);
        $deleted->delete();

        // The tuk tuks list itself is the Tuk Tuk line's packages.
        $this->get('/en/tuk-tuks')->assertRedirect('/en/packages/category/tuk-tuk-rental');

        foreach ([$retired->id, $deleted->id, 99999] as $id) {
            $this->get('/en/tuk-tuks/'.$id)
                ->assertMovedPermanently()
                ->assertRedirect('/en/packages/category/tuk-tuk-rental');
        }

        $this->get('/de/tuk-tuks/99999')
            ->assertMovedPermanently()
            ->assertRedirect('/de/packages/category/'.$this->tukTukLine->slugFor('de'));
    });
});

describe('removed categories and packages', function (): void {
    it('sends the removed Vehicle Rent category to the closest current one, in every language', function (): void {
        $this->rentLine->delete();

        $tukTukPage = fn (string $locale) => '/'.$locale.'/packages/category/'.$this->tukTukLine->slugFor($locale);

        $this->get('/en/packages/category/vehicle-rent')->assertMovedPermanently()->assertRedirect($tukTukPage('en'));
        $this->get('/de/packages/category/fahrzeugvermietung')->assertMovedPermanently()->assertRedirect($tukTukPage('de'));
        $this->get('/ru/packages/category/arenda-transporta')->assertMovedPermanently()->assertRedirect($tukTukPage('ru'));
    });

    it('sends the removed Vehicle Rent category to the packages list when no similar category has packages', function (): void {
        $this->rentLine->delete();
        $this->explorer->update(['is_active' => false]);

        $this->get('/en/packages/category/vehicle-rent')->assertMovedPermanently()->assertRedirect('/en/packages');
    });

    it('sends any other deleted category to the packages list', function (): void {
        $yoga = ProductCategory::query()->create(['kind' => Package::KIND_ACTIVITY, 'name' => ['en' => 'Yoga'], 'is_active' => true]);
        $yoga->delete();

        $this->get('/en/packages/category/yoga')->assertMovedPermanently()->assertRedirect('/en/packages');
    });

    it('sends the deleted Special Tour package to the packages list, even with nothing left of it on file', function (): void {
        $this->get('/en/packages/special-tour')->assertMovedPermanently()->assertRedirect('/en/packages');
        $this->get('/de/packages/special-tour')->assertMovedPermanently()->assertRedirect('/de/packages');
    });

    it('sends any deleted package to the packages list', function (): void {
        $slug = $this->explorer->slugFor('de');
        $this->explorer->delete();

        $this->get('/en/packages/island-explorer')->assertMovedPermanently()->assertRedirect('/en/packages');
        $this->get('/de/packages/'.$slug)->assertMovedPermanently()->assertRedirect('/de/packages');
    });

    it('still answers 404 for a hidden category, a hidden package and a slug that never existed', function (): void {
        $this->tukTukLine->update(['is_active' => false]);

        $this->get('/en/packages/category/tuk-tuk-rental')->assertNotFound();
        $this->get('/en/packages/island-explorer')->assertNotFound();
        $this->get('/en/packages/category/no-such-category')->assertNotFound();
        $this->get('/en/packages/no-such-package')->assertNotFound();
    });
});
