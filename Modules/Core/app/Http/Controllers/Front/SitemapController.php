<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Modules\CMS\Models\BlogPost;
use Modules\CMS\Models\Page;
use Modules\Fleet\Models\Vehicle;
use Modules\Localization\Models\Locale;
use Modules\Package\Models\Package;
use Modules\Package\Models\ProductCategory;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * /sitemap.xml and /robots.txt. Same deliberate cross-module reach as
 * HomeController: a sitemap lists every public page of every module.
 *
 * Each URL carries <xhtml:link rel="alternate" hreflang> entries for the
 * same page in every other language (Google's recommended way to tie
 * translations together), using each record's own translated slug.
 */
final class SitemapController extends Controller
{
    /** Listing pages, identical path in every language. */
    private const array STATIC_ROUTES = ['home', 'packages.index', 'pricing', 'faq', 'contact'];

    private const int CACHE_SECONDS = 3600;

    public function sitemap(): Response
    {
        $xml = Cache::remember('seo.sitemap.'.request()->getHost(), self::CACHE_SECONDS, fn () => view('core::seo.sitemap', [
            'groups' => $this->urlGroups(),
            'defaultLocale' => Locale::defaultCode(),
        ])->render());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            // The control panel is also noindex'd; disallowing it just saves
            // crawl budget. The booking flow is intentionally NOT listed —
            // see Modules\Core\Http\Middleware\NoIndex.
            'Disallow: /'.trim((string) config('admin.path', 'control-panel'), '/').'/',
            '',
            'Sitemap: '.url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Every page as a group of language versions: [locale => url] plus the
     * record's last-modified time when there is one.
     *
     * Only pages that answer 200 and are indexable: each query mirrors the
     * checks of the page's own controller, so nothing listed here 404s or
     * redirects, and empty listing pages (noindex, see
     * Seo::ROBOTS_EMPTY_PAGE) are left out.
     *
     * @return array<int, array{urls: array<string, string>, lastmod: ?string}>
     */
    private function urlGroups(): array
    {
        $locales = Locale::activeCached()->pluck('code')->all();
        $groups = [];

        $staticRoutes = BlogPost::query()->published()->exists()
            ? [...self::STATIC_ROUTES, 'blog.index']
            : self::STATIC_ROUTES;

        foreach ($staticRoutes as $routeName) {
            $groups[] = [
                'urls' => array_combine($locales, array_map(fn (string $code) => route($routeName, ['locale' => $code]), $locales)),
                'lastmod' => null,
            ];
        }

        $records = [
            // Airport vehicles have no public page; other units aren't registered.
            ...Vehicle::query()->active()->tracked()->with(['category', 'routeSlugs'])->get()
                ->reject(fn (Vehicle $unit) => $unit->isTransfer())
                ->map(fn (Vehicle $unit) => [$unit, $unit->isStay() ? 'stays.show' : 'fleet.show']),
            ...ProductCategory::query()->active()->whereHas('packages', fn ($q) => $q->listed())->with('routeSlugs')->get()
                ->map(fn (ProductCategory $category) => [$category, 'packages.category']),
            ...Package::query()->active()->currentlyValid()->inVisibleCategory()->with('routeSlugs')->get()
                ->map(fn (Package $package) => [$package, 'packages.show']),
            ...BlogPost::query()->published()->with('routeSlugs')->get()
                ->map(fn (BlogPost $post) => [$post, 'blog.show']),
            ...Page::query()->published()->with('routeSlugs')->get()
                ->map(fn (Page $page) => [$page, 'pages.show']),
        ];

        foreach ($records as [$model, $routeName]) {
            $urls = $this->modelUrls($model, $routeName, $locales);

            if ($urls !== []) {
                $groups[] = ['urls' => $urls, 'lastmod' => $model->updated_at?->toAtomString()];
            }
        }

        return $groups;
    }

    /**
     * @param  string[]  $locales
     * @return array<string, string>
     */
    private function modelUrls(Model $model, string $routeName, array $locales): array
    {
        $urls = [];

        foreach ($locales as $code) {
            $slug = $model->slugFor($code);

            if ($slug === null) {
                continue;
            }

            $url = route($routeName, ['locale' => $code, 'slug' => $slug]);

            if ($this->answeredBy($url, $routeName)) {
                $urls[$code] = $url;
            }
        }

        return $urls;
    }

    /**
     * Whether $url reaches the route it was built from. A CMS page's slug
     * can equal a fixed path (/en/contact, /en/tuk-tuks — the latter a
     * redirect), whose own route then answers instead of the page.
     */
    private function answeredBy(string $url, string $routeName): bool
    {
        try {
            return Route::getRoutes()->match(Request::create($url))->getName() === $routeName;
        } catch (HttpException) {
            return false;
        }
    }
}
