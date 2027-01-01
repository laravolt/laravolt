<?php

declare(strict_types=1);
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravolt\Tests\PackageTest;
use Laravolt\Tests\UnitTest;

/*
|--------------------------------------------------------------------------
| Pest Configuration
|--------------------------------------------------------------------------
|
| Pest-style tests (test()/it() closures) need a base TestCase so that the
| Laravel application from Orchestra Testbench is booted before each test.
| Without this binding, helpers such as config() fail with
| "Target class [config] does not exist.".
|
*/

uses(UnitTest::class)->in('Unit/Media');

uses(PackageTest::class, RefreshDatabase::class)->in('Feature/Media', 'Feature/Platform/SignedInRoutesTest.php', 'Feature/Platform/WorkflowAccessTest.php', 'Feature/Platform/BrandImageTest.php', 'Feature/Platform/FileManagerKeysTest.php', 'Feature/Platform/FlashTextTest.php', 'Feature/Platform/LogoSanitizerTest.php', 'Feature/Platform/LookupParentTest.php', 'Feature/Platform/RestrictedRoutesTest.php', 'Feature/Platform/CanAnyTest.php', 'Feature/Platform/LookupStoreTest.php', 'Feature/Platform/SortableScopeTest.php', 'Feature/Platform/StringableFormTest.php', 'Feature/Platform/UploaderSizeTest.php', 'Feature/Platform/UserManagerTest.php', 'Feature/Platform/RoleManagerTest.php');
