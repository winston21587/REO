<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Clean Laravel 12 TestCase — zero legacy MySQL-on-SQLite polyfill hacks.
}
