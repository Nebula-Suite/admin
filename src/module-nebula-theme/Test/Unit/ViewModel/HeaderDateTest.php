<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\Stdlib\DateTime\Intl\DateFormatterFactory;
use Magento\Framework\Stdlib\DateTime\Timezone;
use Nebula\Theme\ViewModel\HeaderDate;
use PHPUnit\Framework\TestCase;

/**
 * The date pill in the admin header.
 *
 * It printed PHP's date(), which is the server clock in the server's zone, so for the hours
 * around midnight it named a different day than the dashboard widgets, which use the store zone.
 */
class HeaderDateTest extends TestCase
{
    private const AMSTERDAM = 'Europe/Amsterdam';

    private function headerDate(string $locale, string $timezone = self::AMSTERDAM): HeaderDate
    {
        $localeResolver = $this->createStub(ResolverInterface::class);
        $localeResolver->method('getLocale')->willReturn($locale);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($timezone);

        $timezoneService = new Timezone(
            $this->createStub(ScopeResolverInterface::class),
            $localeResolver,
            new DateTime(),
            $scopeConfig,
            'default',
            'general/locale/timezone',
            new DateFormatterFactory()
        );

        return new HeaderDate($timezoneService, $localeResolver);
    }
}
