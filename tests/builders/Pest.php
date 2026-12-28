<?php

/*
 * The same per-test isolation as the main suites, from the file the main suite's Pest.php
 * shares: tests/pest/Support/isolation.php.
 */

$isolation = require __DIR__.'/../pest/Support/isolation.php';

uses()
    ->beforeEach($isolation['beforeEach'])
    ->afterEach($isolation['afterEach'])
    ->in(__DIR__);
