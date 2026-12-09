<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Las páginas viven en js/pages (minúscula); Inertia busca js/Pages y en Linux eso no existe.
        config(['inertia.testing.page_paths' => [resource_path('js/pages')]]);
    }
}
