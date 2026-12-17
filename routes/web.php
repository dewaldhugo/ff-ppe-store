<?php

declare(strict_types=1);

use App\Domain\Catalogue\Urls\CollectionPath;
use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\InvoiceController;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BrandIndexController;
use App\Http\Controllers\CardReturnController;
use App\Http\Controllers\CompareController;
use App\Http\Controllers\FavouriteController;
use App\Http\Controllers\OrderConfirmationController;
use App\Http\Controllers\RobotsTxtController;
use App\Http\Controllers\SearchSuggestController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\RedirectSearchToCategory;
use App\Http\Middleware\RedirectTrailingSlash;
use App\Http\Middleware\ResolveBrandSlugs;
use App\Http\Middleware\ResolveCategoryPath;
use App\Http\Middleware\ResolveProductSlug;
use App\Livewire\Cart\CartPage;
use App\Livewire\Catalogue\CategoryListing;
use App\Livewire\Catalogue\ProductPage;
use App\Livewire\Checkout\CheckoutPage;
use App\Livewire\Favourites\QuickOrder;
use Illuminate\Support\Facades\Route;

// Policy pages with their own views (resources/views/pages/legal). Robots and canonicals are decided in App\Domain\Seo,
// not in the views, like every other real page.
$policies = [
    'terms' => '/terms',
    'privacy' => '/privacy',
    'cookies' => '/cookies',
    'accessibility' => '/accessibility',
    'returns' => '/returns',
    'delivery' => '/delivery',
];

// Only the storefront gets the trailing slash redirect.
Route::middleware(RedirectTrailingSlash::class)->group(function () use ($policies): void {
    Route::view('/', 'home')->name('home');

    Route::view(CollectionPath::index(), 'pages.shop')->name('shop');

    // /products/{slug} now exists, so a visitor trimming a product URL lands here.
    Route::permanentRedirect('/products', CollectionPath::index());

    // The path is the collection's ancestors' URL slugs plus its own. The
    // middleware resolves it and verifies the ancestry before the page mounts.
    Route::get(CollectionPath::index().'/{path}', CategoryListing::class)
        ->where('path', '.+')
        ->middleware(ResolveCategoryPath::class)
        ->name('category');

    Route::get('/products/{slug}', ProductPage::class)
        ->middleware(ResolveProductSlug::class)
        ->name('product');

    // Type-ahead for the search box: JSON, rate limited. Before /search, which it must not be taken for.
    Route::get('/search/suggest', SearchSuggestController::class)->middleware('throttle:60,1')->name('search.suggest');

    // A `category` in the query (the home page's search with a category drop-down) sends the search on to that category's page.
    Route::get('/search', CategoryListing::class)->middleware(RedirectSearchToCategory::class)->name('search');

    Route::get('/brands', BrandIndexController::class)->name('brands');

    // One slug or several joined by commas, sorted: /brands/amblers,safety-jogger.
    // The middleware resolves them (301 to the sorted form, 404 when unknown).
    Route::get('/brands/{brands}', CategoryListing::class)
        ->where('brands', '[A-Za-z0-9\-]+(,[A-Za-z0-9\-]+)*')
        ->middleware(ResolveBrandSlugs::class)
        ->name('brands.show');

    Route::view('/request-a-quote', 'pages.request-quote')->name('quote');
    Route::view('/videos', 'pages.videos')->name('videos');
    Route::view('/size-guide', 'pages.size-guide')->name('size-guide');
    Route::view('/technical-features', 'pages.technical-features')->name('technical-features');
    Route::view('/wear-trials', 'pages.wear-trials')->name('wear-trials');
    Route::view('/careers', 'pages.careers')->name('careers');
    Route::view('/tiger-grip', 'pages.tiger-grip')->name('tiger-grip');
    Route::view('/unsubscribe', 'pages.unsubscribe')->name('unsubscribe');
    Route::view('/about', 'pages.about')->name('about');
    Route::view('/contact', 'pages.contact')->name('contact');

    // Compare up to four products side by side: open to everyone, the choice is in the session. `clear` first, as the id is a number.
    Route::get('/compare', [CompareController::class, 'show'])->name('compare');
    Route::post('/compare/clear', [CompareController::class, 'clear'])->name('compare.clear');
    Route::post('/compare/{productId}', [CompareController::class, 'toggle'])->where('productId', '[0-9]+')->name('compare.toggle');

    // Customer accounts. Every route names the `web` guard: staff use the separate
    // `staff` guard (Lunar) and are never customers.
    Route::middleware('guest:web')->group(function (): void {
        Route::get('/register', [RegisterController::class, 'create'])->name('register');
        Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');

        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

        Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware('throttle:password-email')
            ->name('password.email');

        Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
        Route::post('/reset-password', [NewPasswordController::class, 'store'])
            ->middleware('throttle:password-reset')
            ->name('password.store');
    });

    // Open to everyone, so a double click or an expired session just lands on the home page.
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // My Account: signed-in customers only, with a verified email address while that is required.
    Route::middleware(['auth:web', 'account.verified'])->group(function (): void {
        Route::get('/account', [AccountController::class, 'show'])->name('account');
        Route::put('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
        Route::put('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');

        // Order history and invoices: the customer's own placed orders only (404 for anyone else's).
        Route::get('/account/orders', [OrderController::class, 'index'])->name('account.orders');
        Route::get('/account/orders/{reference}', [OrderController::class, 'show'])
            ->where('reference', '[A-Za-z0-9\-]+')
            ->name('account.orders.show');
        Route::post('/account/orders/{reference}/reorder', [OrderController::class, 'reorder'])
            ->where('reference', '[A-Za-z0-9\-]+')
            ->name('account.orders.reorder');
        Route::get('/account/invoices', [InvoiceController::class, 'index'])->name('account.invoices');
        Route::get('/account/invoices/{reference}', [InvoiceController::class, 'show'])
            ->where('reference', '[A-Za-z0-9\-]+')
            ->name('account.invoices.show');

        // Saved delivery addresses. The id is looked up in the customer's own address book, so another customer's id is a 404.
        Route::get('/account/addresses', [AddressController::class, 'index'])->name('account.addresses');
        Route::get('/account/addresses/create', [AddressController::class, 'create'])->name('account.addresses.create');
        Route::post('/account/addresses', [AddressController::class, 'store'])->name('account.addresses.store');
        Route::get('/account/addresses/{addressId}/edit', [AddressController::class, 'edit'])->whereNumber('addressId')->name('account.addresses.edit');
        Route::put('/account/addresses/{addressId}', [AddressController::class, 'update'])->whereNumber('addressId')->name('account.addresses.update');
        Route::delete('/account/addresses/{addressId}', [AddressController::class, 'destroy'])->whereNumber('addressId')->name('account.addresses.destroy');
        Route::post('/account/addresses/{addressId}/default', [AddressController::class, 'makeDefault'])->whereNumber('addressId')->name('account.addresses.default');
    });

    // The cart is for signed-in customers: guests see no prices and cannot order. Verifying the
    // email address is not needed to shop, as it is not needed to see prices.
    Route::get('/cart', CartPage::class)->middleware('auth:web')->name('cart');

    // Favourites: saved products, for signed-in customers (a guest has no account to save them to).
    Route::get('/favourites', [FavouriteController::class, 'index'])->middleware('auth:web')->name('favourites');
    // The quick order form: pick a colour and size for each favourite and add it to the order.
    Route::get('/favourites/quick-order', QuickOrder::class)->middleware('auth:web')->name('favourites.quick-order');
    // The parameter is not called `product`: Lunar binds that name to its Product model, by its own key.
    Route::post('/favourites/{productId}', [FavouriteController::class, 'toggle'])
        ->where('productId', '[0-9]+')
        ->middleware('auth:web')
        ->name('favourites.toggle');

    // Checkout: signed-in customers with something in their cart (an empty cart goes back to /cart).
    // The confirmation shows an order only to the customer who placed it.
    Route::get('/checkout', CheckoutPage::class)->middleware('auth:web')->name('checkout');
    // Stripe sends the customer back here after the card form, with the payment intent in the query.
    Route::get('/checkout/card-return', CardReturnController::class)->middleware('auth:web')->name('checkout.card-return');
    Route::get('/checkout/complete/{reference}', OrderConfirmationController::class)
        ->where('reference', '[A-Za-z0-9\-]+')
        ->middleware('auth:web')
        ->name('checkout.complete');

    // Email verification. The names are the ones Laravel's notification and request classes look for.
    Route::middleware('auth:web')->group(function (): void {
        Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
            ->middleware('throttle:verification-send')
            ->name('verification.send');
    });

    foreach ($policies as $name => $uri) {
        Route::view($uri, 'pages.legal.'.$name)->name($name);
    }
});

// Crawler files, outside the trailing slash redirect. robots.txt is answered here, per environment (public/robots.txt must not
// exist, or the web server would answer for it). The sitemaps are static files written by `seo:sitemaps` and served from storage.
Route::get('/robots.txt', RobotsTxtController::class)->name('robots');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemaps/{name}.xml', [SitemapController::class, 'show'])->where('name', '[a-z0-9-]+')->name('sitemaps.show');
