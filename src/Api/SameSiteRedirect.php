<?php

declare(strict_types=1);

namespace Sunnysideup\Ecommerce\Api;

use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Middleware\HTTPCacheControlMiddleware;
use SilverStripe\Core\Convert;

/**
 * Sends a visitor who has arrived from another website on to one of our own pages.
 *
 * Browsers do not send a SameSite=Strict cookie (the Silverstripe default for sessions)
 * with a request that another website started, or with the HTTP redirects that follow it.
 * A small page that moves on by itself starts a new request from our own site, so the
 * session is sent without having to loosen the cookie.
 *
 * Only use this with addresses of this website.
 */
class SameSiteRedirect
{
    public static function response(string $url): HTTPResponse
    {
        HTTPCacheControlMiddleware::singleton()->disableCache(true);
        $url = Convert::raw2att($url);
        $title = Convert::raw2xml(_t(self::class . '.LOADING', 'Loading your order ...'));
        $linkText = Convert::raw2xml(_t(self::class . '.CONTINUE', 'Continue'));

        $response = HTTPResponse::create(
            <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <meta name="robots" content="noindex">
                <meta http-equiv="refresh" content="0;url={$url}">
                <title>{$title}</title>
            </head>
            <body>
                <p>{$title} <a href="{$url}">{$linkText}</a></p>
            </body>
            </html>
            HTML
        );
        $response->addHeader('Content-Type', 'text/html; charset=utf-8');
        // the address we come from can contain a secret, so it is not passed on
        $response->addHeader('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
