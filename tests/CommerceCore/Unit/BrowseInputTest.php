<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Application\BrowseInput;
use ZendaMod\CommerceCore\Application\MarketApplication;
use ZendaMod\CommerceCore\Application\WebshopApplication;

return static function(callable $check, callable $throws): void {
    // Only exercise pure request methods: constructors and persistence are not used.
    $market = (new ReflectionClass(MarketApplication::class))->newInstanceWithoutConstructor();
    $webshop = (new ReflectionClass(WebshopApplication::class))->newInstanceWithoutConstructor();
    foreach ([$market, $webshop] as $application) {
        $sizeKey = $application instanceof MarketApplication ? 'limit' : 'per_page';
        $default = $application instanceof MarketApplication ? 20 : 24;
        foreach ([[3], [], true, false, new stdClass()] as $invalid) {
            $request = $application->browseRequest(['page' => $invalid, 'per_page' => $invalid]);
            $check($request['page'] === 1, 'Malformed page uses first page');
            $check($request[$sizeKey] === $default, 'Malformed page size uses storefront default');
        }
        foreach ([['3', '500', 3, 100], [0, -5, 1, 1], ['invalid', '', 1, 1], [2.9, '12', 2, 12]] as [$page, $size, $expectedPage, $expectedSize]) {
            $request = $application->browseRequest(['page' => $page, 'limit' => $size]);
            $check($request['page'] === $expectedPage && $request[$sizeKey] === $expectedSize, 'Scalar pagination coercion and bounds remain compatible');
        }
        $check($application->browseRequest(['per_page' => '7', 'limit' => '9'])[$sizeKey] === 7, 'Explicit page size retains alias precedence');
    }
    $check($market->browseRequest(['market_page' => '4', 'page' => '2'])['page'] === 4, 'Market-specific page alias retains precedence');
    foreach ([
        [['keyword' => ' Kris ', 'q' => 'Sword', 'currency_code' => ' WCOIN ', 'currency' => 'ZEN'], ['keyword' => 'Kris', 'currency_code' => 'WCOIN']],
        [['keyword' => [], 'q' => ' Sword ', 'currency_code' => ' ', 'currency' => ' ZEN '], ['keyword' => 'Sword', 'currency_code' => 'ZEN']],
        [['keyword' => false, 'q' => [], 'currency_code' => [], 'currency' => false], []],
    ] as [$input, $expected]) {
        $browse = $webshop->browseRequest($input)['filters'];
        $packages = $webshop->packageRequest($input)['filters'];
        foreach (['keyword', 'currency_code'] as $key) {
            $check(($browse[$key] ?? null) === ($expected[$key] ?? null), 'Browse text aliases retain precedence and trimming');
            $check(($packages[$key] ?? null) === ($expected[$key] ?? null), 'Packages use the same text aliases as browse');
        }
    }
    $check(BrowseInput::firstText([], ['keyword', 'q']) === null, 'Absent text stays absent');
};