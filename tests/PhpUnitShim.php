<?php

declare(strict_types=1);

namespace PHPUnit\Framework;

use Countable;
use RuntimeException;
use Throwable;

if (!class_exists(AssertionFailedError::class, false)) {
    final class AssertionFailedError extends RuntimeException
    {
    }
}

if (!class_exists(TestCase::class, false)) {
    abstract class TestCase
    {
        private ?string $expectedExceptionClass = null;

        private ?string $expectedExceptionMessage = null;

        private int $assertionCount = 0;

        protected function setUp(): void
        {
        }

        protected function tearDown(): void
        {
        }

        final public function runTestMethod(string $method): int
        {
            $this->expectedExceptionClass = null;
            $this->expectedExceptionMessage = null;
            $this->assertionCount = 0;

            $output = '';
            ob_start();
            try {
                $this->setUp();
                $this->{$method}();
                $this->verifyExpectedExceptionNotThrown();
            } catch (Throwable $e) {
                $this->verifyCaughtException($e);
            } finally {
                $buffer = ob_get_clean();
                $output = is_string($buffer) ? $buffer : '';
                $this->tearDown();
            }

            if ($output !== '') {
                throw new AssertionFailedError('Test emitted unexpected output: ' . $output);
            }

            return $this->assertionCount;
        }

        protected function expectException(string $exceptionClass): void
        {
            $this->expectedExceptionClass = $exceptionClass;
        }

        protected function expectExceptionMessage(string $messageFragment): void
        {
            $this->expectedExceptionMessage = $messageFragment;
        }

        protected function fail(string $message = 'Test failed.'): never
        {
            throw new AssertionFailedError($message);
        }

        protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
        {
            $this->assertionCount++;
            if ($expected !== $actual) {
                $detail = $message !== '' ? $message : sprintf(
                    'Failed asserting that %s is identical to %s.',
                    var_export($actual, true),
                    var_export($expected, true),
                );
                throw new AssertionFailedError($detail);
            }
        }

        protected function assertTrue(bool $condition, string $message = ''): void
        {
            $this->assertSame(true, $condition, $message !== '' ? $message : 'Failed asserting that false is true.');
        }

        protected function assertFalse(bool $condition, string $message = ''): void
        {
            $this->assertSame(false, $condition, $message !== '' ? $message : 'Failed asserting that true is false.');
        }

        protected function assertNotNull(mixed $actual, string $message = ''): void
        {
            $this->assertionCount++;
            if ($actual === null) {
                throw new AssertionFailedError($message !== '' ? $message : 'Failed asserting that null is not null.');
            }
        }

        protected function assertNull(mixed $actual, string $message = ''): void
        {
            $this->assertionCount++;
            if ($actual !== null) {
                throw new AssertionFailedError($message !== '' ? $message : 'Failed asserting that value is null.');
            }
        }

        /**
         * @param Countable|array<mixed> $haystack
         */
        protected function assertCount(int $expectedCount, Countable|array $haystack, string $message = ''): void
        {
            $this->assertSame(
                $expectedCount,
                count($haystack),
                $message !== '' ? $message : sprintf('Expected count %d, got %d.', $expectedCount, count($haystack)),
            );
        }

        protected function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
        {
            $this->assertionCount++;
            if (!str_contains($haystack, $needle)) {
                $detail = $message !== '' ? $message : sprintf('Failed asserting that "%s" contains "%s".', $haystack, $needle);
                throw new AssertionFailedError($detail);
            }
        }

        protected function assertStringNotContainsString(string $needle, string $haystack, string $message = ''): void
        {
            $this->assertionCount++;
            if (str_contains($haystack, $needle)) {
                $detail = $message !== '' ? $message : sprintf('Failed asserting that "%s" does not contain "%s".', $haystack, $needle);
                throw new AssertionFailedError($detail);
            }
        }

        /**
         * @param array<mixed> $array
         */
        protected function assertArrayHasKey(int|string $key, array $array, string $message = ''): void
        {
            $this->assertionCount++;
            if (!array_key_exists($key, $array)) {
                $detail = $message !== '' ? $message : sprintf('Failed asserting that array has key "%s".', (string) $key);
                throw new AssertionFailedError($detail);
            }
        }

        private function verifyExpectedExceptionNotThrown(): void
        {
            if ($this->expectedExceptionClass !== null) {
                throw new AssertionFailedError(
                    sprintf('Failed asserting that exception of type "%s" is thrown.', $this->expectedExceptionClass),
                );
            }

            if ($this->expectedExceptionMessage !== null) {
                throw new AssertionFailedError(
                    sprintf('Failed asserting that exception with message "%s" is thrown.', $this->expectedExceptionMessage),
                );
            }
        }

        private function verifyCaughtException(Throwable $e): void
        {
            if ($e instanceof AssertionFailedError && $this->expectedExceptionClass !== AssertionFailedError::class) {
                throw $e;
            }

            if ($this->expectedExceptionClass === null && $this->expectedExceptionMessage === null) {
                throw $e;
            }

            $this->assertExpectedExceptionMatches($e);
        }

        private function assertExpectedExceptionMatches(Throwable $e): void
        {
            if ($this->expectedExceptionClass !== null && !is_a($e, $this->expectedExceptionClass)) {
                throw new AssertionFailedError(sprintf(
                    'Expected exception "%s", got "%s": %s',
                    $this->expectedExceptionClass,
                    $e::class,
                    $e->getMessage(),
                ));
            }

            $this->assertionCount++;
            if ($this->expectedExceptionMessage !== null && !str_contains($e->getMessage(), $this->expectedExceptionMessage)) {
                throw new AssertionFailedError(sprintf(
                    'Expected exception message containing "%s", got "%s".',
                    $this->expectedExceptionMessage,
                    $e->getMessage(),
                ));
            }
        }
    }
}
