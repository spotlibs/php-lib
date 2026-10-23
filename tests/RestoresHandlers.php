<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\After;

/**
 * Restores PHP error/exception handlers left registered by the booted
 * Lumen application.
 *
 * Lumen's Application constructor calls set_error_handler() and
 * set_exception_handler() (see RegistersExceptionHandlers) once per boot
 * but never restores them. Under PHPUnit 11+ a test that leaves handlers
 * registered is reported as risky, and with failOnRisky enabled that fails
 * the suite.
 *
 * Each test boots a single application instance, so exactly one error
 * handler and one exception handler are added. This trait pops them after
 * the test using PHPUnit's After attribute hook, which runs for classes
 * that extend the Lumen TestCase directly as well as those extending
 * Tests\TestCase.
 */
trait RestoresHandlers
{
    #[After]
    protected function restoreRegisteredHandlers(): void
    {
        restore_error_handler();
        restore_exception_handler();
    }
}
