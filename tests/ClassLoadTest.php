<?php

declare(strict_types=1);

namespace kim\present\utils\identifier\tests;

use PHPUnit\Framework\TestCase;

final class ClassLoadTest extends TestCase{

    public function testClassLoads() : void{
        self::assertTrue(class_exists(\kim\present\utils\identifier\IdentifierUtils::class));
    }
}
