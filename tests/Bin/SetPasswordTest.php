<?php

declare(strict_types=1);

namespace Tests\Bin;

use PHPUnit\Framework\TestCase;

final class SetPasswordTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/elo-auth-' . bin2hex(random_bytes(4)) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        @unlink($this->file . '.tmp');
    }

    /** @return array{int, string} kod wyjścia i komunikaty */
    private function runScript(string $role, string $input): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../../bin/set-password.php', $role, $this->file],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output];
    }

    /** @return array<string, mixed> */
    private function config(): array
    {
        $data = json_decode((string) file_get_contents($this->file), true);
        self::assertIsArray($data);

        return $data;
    }

    public function testSetsBothPasswordsWithoutLosingTheOther(): void
    {
        [$code] = $this->runScript('admin', "haslo-admina\nhaslo-admina\n");
        self::assertSame(0, $code);
        [$code] = $this->runScript('viewer', "haslo-znajomych\nhaslo-znajomych\n");
        self::assertSame(0, $code);

        $config = $this->config();
        self::assertTrue(password_verify('haslo-admina', (string) $config['password_hash']));
        self::assertTrue(password_verify('haslo-znajomych', (string) $config['viewer_password_hash']));
    }

    public function testConvertsLegacyFormatAndDropsPlainTextPassword(): void
    {
        file_put_contents($this->file, json_encode([['password' => 'stare']]));

        [$code] = $this->runScript('viewer', "haslo-znajomych\nhaslo-znajomych\n");
        self::assertSame(0, $code);
        self::assertSame('stare', $this->config()['password']);

        [$code] = $this->runScript('admin', "haslo-admina\nhaslo-admina\n");
        self::assertSame(0, $code);
        self::assertArrayNotHasKey('password', $this->config());
        self::assertArrayHasKey('viewer_password_hash', $this->config());
    }

    public function testRejectsShortOrMismatchedPasswordWithoutChangingFile(): void
    {
        file_put_contents($this->file, '{"password_hash": "bez-zmian"}');

        [$code, $output] = $this->runScript('viewer', "krotkie\nkrotkie\n");
        self::assertSame(1, $code);
        self::assertStringContainsString('co najmniej', $output);

        [$code, $output] = $this->runScript('viewer', "haslo-znajomych\ninne-haslo\n");
        self::assertSame(1, $code);
        self::assertStringContainsString('różnią', $output);

        self::assertSame(['password_hash' => 'bez-zmian'], $this->config());
    }

    public function testRejectsUnknownRoleAndBrokenFile(): void
    {
        [$code] = $this->runScript('root', "haslo-admina\nhaslo-admina\n");
        self::assertSame(1, $code);

        file_put_contents($this->file, '{zepsuty');
        [$code, $output] = $this->runScript('admin', "haslo-admina\nhaslo-admina\n");
        self::assertSame(1, $code);
        self::assertStringContainsString('JSON', $output);
        self::assertSame('{zepsuty', file_get_contents($this->file));
    }
}
