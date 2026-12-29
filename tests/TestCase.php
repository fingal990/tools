<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Switches the Chinese storefront on (it is off by default: STOREFRONT_LOCALES=en).
     */
    protected function enableChineseStorefront(): static
    {
        config(['shop.storefront_locales' => ['en', 'zh_CN']]);

        return $this;
    }
}
