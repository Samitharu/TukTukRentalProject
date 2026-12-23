<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Modules\CMS\Models\Page;
use Modules\Core\Support\Seo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PageController extends Controller
{
    public function show(string $locale, string $slug): View|RedirectResponse
    {
        $fallback = Page::fallbackLocale();

        // Not translated into this language yet: the page under its
        // English slug, shown in English (see Page::slugFor()).
        $page = Page::findBySlug($locale, $slug)
            ?? ($locale !== $fallback ? Page::findBySlug($fallback, $slug) : null);

        if ($page === null || ! $page->is_published) {
            throw new NotFoundHttpException();
        }

        $page->load('routeSlugs');

        // Translated since: the English slug (still linked from the footer)
        // moves on to the page's own slug in this language.
        if ($page->slugFor($locale) !== $slug) {
            return redirect()->route('pages.show', $page->slugFor($locale), 301);
        }

        $titleLocale = $page->shownLocale('title', $locale);
        $contentLocale = $page->shownLocale('content', $locale);

        return view('cms::front.page', [
            'page' => $page,
            // Marks English text on a page of another language.
            'titleLang' => $titleLocale !== $locale ? $titleLocale : null,
            'contentLang' => $contentLocale !== $locale ? $contentLocale : null,
            'alternates' => Seo::alternatesForModel($page, 'pages.show'),
            'schema' => [Seo::breadcrumbs([
                [__('core::front.nav_home'), route('home')],
                [(string) $page->title, url()->current()],
            ])],
        ]);
    }
}
