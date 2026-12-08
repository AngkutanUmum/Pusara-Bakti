<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Bukti uang diunggah ke disk local; tes tidak boleh menulis ke storage/ yang sungguhan.
        Storage::fake('local', ['serve' => true]);
    }
}
