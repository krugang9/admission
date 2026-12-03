<?php
namespace Tests;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
abstract class TestCase extends BaseTestCase {
    protected function setUp():void {
        parent::setUp();
        if(config('database.connections.mysql.database')!=='admission_laravel_test'||!in_array(config('database.connections.mysql.host'),['127.0.0.1','localhost'],true))throw new \RuntimeException('Tests must use the dedicated local admission_laravel_test database.');
        $this->withoutVite();
    }
}
