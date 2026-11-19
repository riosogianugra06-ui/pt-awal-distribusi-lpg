<?php

namespace Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Cegah N+1: relasi pada kumpulan model harus di-eager-load.
        Model::preventLazyLoading();

        // Test tidak boleh memanggil layanan HTTP sungguhan.
        Http::preventStrayRequests();
    }
}
