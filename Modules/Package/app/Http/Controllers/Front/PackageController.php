<?php

declare(strict_types=1);

namespace Modules\Package\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Modules\CMS\Models\Review;
use Modules\Core\Support\Seo;
use Modules\Fleet\Models\Vehicle;
use Modules\Package\Models\Package;
use Modules\Package\Models\PackagePricingTier;
use Modules\Package\Models\ProductCategory;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PackageController extends Controller
{
    /** Individual reviews listed in the Product schema (the rating counts them all). */
    private const MAX_SCHEMA_REVIEWS = 5;

    /**
     * Every visible category with its packages, in the admin's order —
     * categories without a listed package are left out.
     */
    public function index(): View
    {
        $categories = $this->visibleCategories()
            ->with(['packages' => fn ($q) => $this->listedPackages($q)])
            ->get()
            ->filter(fn (ProductCategory $category) => $category->packages->isNotEmpty())
            ->values();

        return view('package::front.index', [
            'categories' => $categories,
            'tabs' => $categories,
        ]);
    }

    public function category(string $locale, string $slug): View|RedirectResponse
    {
        $category = ProductCategory::findBySlug($locale, $slug);

        if ($category === null || ! $category->is_active) {
            return $this->removedCategoryRedirect($locale, $slug) ?? throw new NotFoundHttpException();
        }

        $category->load(['routeSlugs', 'packages' => fn ($q) => $this->listedPackages($q)]);

        return view('package::front.category', [
            'category' => $category,
            'tabs' => $this->visibleCategories()->whereHas('packages', fn ($q) => $q->listed())->get(),
            // Nothing on show: not worth indexing (and left out of the sitemap).
            'robots' => $category->packages->isEmpty() ? Seo::ROBOTS_EMPTY_PAGE : null,
            'image' => $category->imageUrl(),
            'alternates' => Seo::alternatesForModel($category, 'packages.category'),
            'schema' => [
                Seo::breadcrumbs([
                    [__('core::front.nav_home'), route('home')],
                    [__('core::front.nav_packages'), route('packages.index')],
                    [(string) $category->name, url()->current()],
                ]),
            ],
        ]);
    }

    public function pricing(): View
    {
        $packages = Package::query()
            ->active()
            ->currentlyValid()
            ->inVisibleCategory()
            ->with(['pricingTiers', 'routeSlugs' => fn ($q) => $q->where('locale', app()->getLocale())])
            ->orderBy('sort_order')
            ->get();

        return view('package::front.pricing', compact('packages'));
    }

    public function show(string $locale, string $slug): View|RedirectResponse
    {
        $package = Package::findBySlug($locale, $slug);

        if ($package === null) {
            return $this->oldPackageLinkRedirect($locale, $slug) ?? throw new NotFoundHttpException();
        }

        if (! $package->isPubliclyVisible()) {
            throw new NotFoundHttpException();
        }

        $package->load(['pricingTiers', 'seasons', 'addons', 'images', 'liveOffers', 'routeSlugs', 'productCategory.routeSlugs']);

        // "Where you'll stay": the cabanas/rooms this package can be booked
        // into, each with its own map pin.
        $stayUnits = $package->isStay()
            ? Vehicle::query()
                ->whereIn('id', $package->eligibleVehicleIds())
                ->with(['images', 'routeSlugs' => fn ($q) => $q->where('locale', app()->getLocale())])
                ->orderBy('id')
                ->get()
            : collect();

        $image = Seo::storageImage($package->primaryImage()?->path);
        $category = $package->productCategory;
        $categorySlug = $category?->slugFor(app()->getLocale());

        return view('package::front.show', [
            'package' => $package,
            'stayUnits' => $stayUnits,
            'image' => $image,
            'whatsappUrl' => $package->isBookableOnline() ? null : $this->whatsappUrl($package),
            'alternates' => Seo::alternatesForModel($package, 'packages.show'),
            'schema' => [
                $this->productSchema($package, $image),
                Seo::breadcrumbs(array_values(array_filter([
                    [__('core::front.nav_home'), route('home')],
                    [__('core::front.nav_packages'), route('packages.index')],
                    $categorySlug !== null ? [(string) $category->name, route('packages.category', $categorySlug)] : null,
                    [(string) $package->name, url()->current()],
                ]))),
            ],
        ]);
    }

    /**
     * Old links to a package with no page under this slug: a numeric ID (the
     * URLs from before slugs) goes to that package's page, or to the packages
     * list when it has none any more; a deleted package goes to the packages
     * list. Null for a slug that never existed, which stays a 404.
     */
    private function oldPackageLinkRedirect(string $locale, string $slug): ?RedirectResponse
    {
        if (ctype_digit($slug)) {
            $package = Package::query()->with('productCategory')->find((int) $slug);
            $current = $package?->isPubliclyVisible() ? $package->slugFor($locale) : null;

            return $current !== null
                ? redirect()->route('packages.show', $current, 301)
                : redirect()->route('packages.index', status: 301);
        }

        if (in_array($slug, config('package.retired_slugs.packages', []), true) || Package::slugOfRemovedRecord($locale, $slug)) {
            return redirect()->route('packages.index', status: 301);
        }

        return null;
    }

    /**
     * A category taken off the website: to the closest current category —
     * the first, in website order, of the booking style its retired slug is
     * listed with (config package.retired_slugs) that has packages on show —
     * or else the packages list, as is any deleted category. Null for a
     * category only hidden for now, or a slug that never existed: a 404.
     */
    private function removedCategoryRedirect(string $locale, string $slug): ?RedirectResponse
    {
        $kind = config('package.retired_slugs.categories', [])[$slug] ?? null;

        if ($kind !== null) {
            $closest = $this->visibleCategories()
                ->where('kind', $kind)
                ->whereHas('packages', fn ($q) => $q->listed())
                ->first()
                ?->slugFor($locale);

            return $closest !== null
                ? redirect()->route('packages.category', $closest, 301)
                : redirect()->route('packages.index', status: 301);
        }

        return ProductCategory::slugOfRemovedRecord($locale, $slug)
            ? redirect()->route('packages.index', status: 301)
            : null;
    }

    /**
     * @return Builder<ProductCategory>
     */
    private function visibleCategories(): Builder
    {
        return ProductCategory::query()
            ->active()
            ->with(['routeSlugs' => fn ($q) => $q->where('locale', app()->getLocale())])
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Relations\HasMany<Package>|Builder<Package>  $query
     */
    private function listedPackages($query): void
    {
        $query->listed()
            // routeSlugs: avoids one slugFor() query per package card.
            ->with(['pricingTiers', 'images', 'liveOffers', 'routeSlugs' => fn ($q) => $q->where('locale', app()->getLocale())])
            ->orderBy('sort_order');
    }

    /**
     * Activities are booked by message for now: WhatsApp click-to-chat
     * with the package named, in the customer's language.
     */
    private function whatsappUrl(Package $package): string
    {
        return 'https://wa.me/'.config('core.business.whatsapp')
            .'?text='.rawurlencode(__('core::front.packages_whatsapp_message', ['package' => $package->name]));
    }

    /**
     * schema.org Product with an AggregateOffer spanning the package's
     * pricing tiers ("from X per day/night"), so search results can show
     * the starting price.
     *
     * @return array<string, mixed>
     */
    private function productSchema(Package $package, ?string $image): array
    {
        // Same prices the page shows: with a minimum of several hours, the price of those hours.
        $prices = $package->pricingTiers
            ->map(fn (PackagePricingTier $tier) => round((float) $tier->price * ($package->pricedHours($tier) ?? 1), 2))
            ->filter(fn (float $price) => $price > 0);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $package->name,
            'description' => Seo::description((string) $package->description) ?: null,
            'image' => $image ?? Seo::defaultImage(),
            'category' => $package->productCategory?->getTranslation('name', 'en', false) ?: ($package->isStay() ? 'Accommodation package' : 'Tuk tuk rental'),
            'brand' => ['@type' => 'Brand', 'name' => config('app.name')],
            'offers' => $prices->isEmpty() ? null : array_filter([
                '@type' => 'AggregateOffer',
                'priceCurrency' => config('pricing.default_currency'),
                'lowPrice' => $prices->min(),
                'highPrice' => $prices->max(),
                'offerCount' => $prices->count(),
                'availability' => 'https://schema.org/InStock',
                'url' => url()->current(),
                'priceValidUntil' => $package->valid_until?->toDateString(),
            ], fn ($value) => $value !== null),
            ...$this->reviewSchema($package),
        ], fn ($value) => $value !== null);
    }

    /**
     * aggregateRating + the most recent reviews, from approved reviews left
     * on bookings of this package only. Empty when there are none, so the
     * Product carries no rating at all rather than a 0 or a placeholder.
     *
     * @return array{aggregateRating?: array<string, mixed>, review?: array<int, array<string, mixed>>}
     */
    private function reviewSchema(Package $package): array
    {
        $reviews = Review::query()
            ->approved()
            ->forPackage($package->id)
            // A star rating outside 1–5 is bad data, not a review.
            ->whereBetween('rating', [1, 5]);

        $stats = (clone $reviews)->toBase()
            ->selectRaw('COUNT(*) AS review_count, AVG(rating) AS average_rating')
            ->first();

        $count = (int) ($stats->review_count ?? 0);

        if ($count === 0) {
            return [];
        }

        $rating = fn (int $value): array => ['@type' => 'Rating', 'ratingValue' => $value, 'bestRating' => 5, 'worstRating' => 1];

        return [
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $stats->average_rating, 1),
                'reviewCount' => $count,
                'bestRating' => 5,
                'worstRating' => 1,
            ],
            'review' => $reviews
                ->latest()
                ->latest('id')
                ->limit(self::MAX_SCHEMA_REVIEWS)
                ->get(['customer_name', 'rating', 'content', 'created_at'])
                ->map(fn (Review $review): array => array_filter([
                    '@type' => 'Review',
                    'author' => ['@type' => 'Person', 'name' => $review->customer_name],
                    'datePublished' => $review->created_at?->toDateString(),
                    'reviewRating' => $rating($review->rating),
                    // Star-only reviews have no text; leave the body out.
                    'reviewBody' => trim((string) $review->content) !== '' ? (string) $review->content : null,
                ], fn ($value) => $value !== null))
                ->all(),
        ];
    }
}
