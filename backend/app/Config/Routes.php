<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
// Google retrieves files by opaque attachment key. Upload and all workspace routes require a session.
$routes->get('api/v1/post-media/(:segment)', 'Api\V1\PostMedia::show/$1');
$routes->get('/', 'Home::index');

// ---------------------------------------------------------------
// API v1 (JSON). All backend API routes live under /api/v1.
// ---------------------------------------------------------------
$routes->group('api/v1', static function (RouteCollection $routes): void {
    $routes->get('health', 'Api\V1\Health::index');

    // Login establishes identity. The accounts OAuth routes grant Business Profile permissions separately.
    $routes->get('auth/google', 'Api\V1\Auth::start');
    $routes->get('auth/google/callback', 'Api\V1\Auth::callback');
    $routes->get('auth/me', 'Api\V1\Auth::me', ['filter' => 'workspace']);
    $routes->post('auth/logout', 'Api\V1\Auth::logout', ['filter' => 'workspace']);

    // Google Accounts & OAuth 2.0
    $routes->get('accounts', 'Api\V1\Accounts::index', ['filter' => 'workspace']);
    $routes->get('accounts/oauth-url', 'Api\V1\Accounts::getOAuthUrl', ['filter' => 'workspace']);
    $routes->get('accounts/oauth-redirect', 'Api\V1\Accounts::oauthRedirect', ['filter' => 'workspace']);
    $routes->get('accounts/callback', 'Api\V1\Accounts::callback', ['filter' => 'workspace']);
    $routes->post('accounts/(:num)/import', 'Api\V1\Accounts::importLocations/$1', ['filter' => 'workspace']);
    $routes->delete('accounts/(:num)', 'Api\V1\Accounts::disconnect/$1', ['filter' => 'workspace']);

    $routes->get('merchant/callback', 'Api\V1\MerchantProducts::callback', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/products', 'Api\V1\MerchantProducts::index/$1', ['filter' => 'workspace']);
    $routes->post('businesses/(:num)/products/authorize', 'Api\V1\MerchantProducts::authorize/$1', ['filter' => 'workspace']);
    $routes->post('businesses/(:num)/products', 'Api\V1\MerchantProducts::save/$1', ['filter' => 'workspace']);
    $routes->put('businesses/(:num)/products', 'Api\V1\MerchantProducts::save/$1', ['filter' => 'workspace']);

    // Businesses & In-Page Synchronization
    $routes->get('businesses', 'Api\V1\Businesses::index', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/performance', 'Api\V1\BusinessPerformance::index/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/photos', 'Api\V1\BusinessPhotos::index/$1', ['filter' => 'workspace']);
    $routes->post('businesses/(:num)/photos', 'Api\V1\BusinessPhotos::upload/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/profile-editor', 'Api\V1\ProfileEditor::show/$1', ['filter' => 'workspace']);
    $routes->put('businesses/(:num)/profile-editor', 'Api\V1\ProfileEditor::save/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/profile-categories', 'Api\V1\ProfileEditor::categories/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/profile-attributes', 'Api\V1\ProfileEditor::attributes/$1', ['filter' => 'workspace']);
    $routes->put('businesses/(:num)/profile-attributes', 'Api\V1\ProfileEditor::saveAttributes/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)', 'Api\V1\Businesses::show/$1', ['filter' => 'workspace']);
    $routes->put('businesses/(:num)', 'Api\V1\Businesses::update/$1', ['filter' => 'workspace']);
    $routes->post('businesses/(:num)/sync', 'Api\V1\Businesses::sync/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/google-updates', 'Api\V1\Businesses::googleUpdates/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/sync-status', 'Api\V1\Businesses::syncStatus/$1', ['filter' => 'workspace']);

    // Dashboard Overview
    $routes->get('dashboard/summary', 'Api\V1\Dashboard::summary', ['filter' => 'workspace']);


    $routes->post('businesses/(:num)/reviews/import', 'Api\V1\Reviews::import/$1', ['filter' => 'workspace']);
    // Reviews and reply rules
    $routes->get('reviews', 'Api\V1\Reviews::index', ['filter' => 'workspace']);
    $routes->post('reviews/(:num)/reply', 'Api\V1\Reviews::reply/$1', ['filter' => 'workspace']);
    $routes->put('reviews/(:num)/photo', 'Api\V1\Reviews::photo/$1', ['filter' => 'workspace']);

    $routes->post('post-media', 'Api\V1\PostMedia::upload', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/posts', 'Api\V1\Posts::googleIndex/$1', ['filter' => 'workspace']);
    $routes->get('businesses/(:num)/posts/(:segment)', 'Api\V1\Posts::googleShow/$1/$2', ['filter' => 'workspace']);
    $routes->put('businesses/(:num)/posts/(:segment)', 'Api\V1\Posts::googleUpdate/$1/$2', ['filter' => 'workspace']);
    $routes->delete('businesses/(:num)/posts/(:segment)', 'Api\V1\Posts::googleDelete/$1/$2', ['filter' => 'workspace']);
    $routes->put('posts/(:num)', 'Api\V1\Posts::create/$1', ['filter' => 'workspace']);

    // Business Posts & Multi-Location Scheduling
    $routes->get('posts', 'Api\V1\Posts::index', ['filter' => 'workspace']);
    $routes->post('posts', 'Api\V1\Posts::create', ['filter' => 'workspace']);
    $routes->delete('posts/(:num)', 'Api\V1\Posts::delete/$1', ['filter' => 'workspace']);
    $routes->post('posts/(:num)/publish-now', 'Api\V1\Posts::publishNow/$1', ['filter' => 'workspace']);

    // Change History & Audit Trail
    $routes->get('notifications', 'Api\V1\ChangeHistory::notifications', ['filter' => 'workspace']);
    $routes->get('change-history', 'Api\V1\ChangeHistory::index', ['filter' => 'workspace']);

    // Application Settings
    $routes->get('review-rules', 'Api\V1\ReviewRules::index', ['filter' => 'workspace']);
    $routes->put('review-rules', 'Api\V1\ReviewRules::save', ['filter' => 'workspace']);
    $routes->get('settings', 'Api\V1\Settings::index', ['filter' => 'workspace']);
    $routes->put('settings', 'Api\V1\Settings::update', ['filter' => 'workspace']);

    // CORS preflight handler for any API v1 route
    $routes->options('(:any)', static function () {
        return service('response')->setStatusCode(200);
    });
});
