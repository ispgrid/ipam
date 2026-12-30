<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| The tests run inside an ISPGrid checkout, with its TestCase, factories and database. From the checkout:
|   ISPGRID_ADDONS=on php vendor/bin/pest --test-directory=vendor/ispgrid/ipam/tests vendor/ispgrid/ipam/tests
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in(__DIR__);
