<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\GenerateSshKeyCommand;
use App\Service\VanguardService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests Laravel : GenerateSSHKeyCommandTest.
 */
final class GenerateSshKeyCommandTest extends TestCase
{
    private string $directory;

    private BufferedOutput $output;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/vanguard-ssh-'.bin2hex(random_bytes(4));
        $this->output = new BufferedOutput();
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testItGeneratesAnRsaKeyProtectedByThePassphrase(): void
    {
        $status = $this->generate('secret');

        self::assertSame(Command::SUCCESS, $status, $this->output->fetch());
        self::assertStringStartsWith('ssh-rsa ', (string) file_get_contents($this->directory.'/key.pub'));
        self::assertStringEndsWith(" worker@vanguard.test\n", (string) file_get_contents($this->directory.'/key.pub'));
        self::assertSame(0700, fileperms($this->directory) & 0777);
    }

    public function testItKeepsExistingKeys(): void
    {
        mkdir($this->directory);
        file_put_contents($this->directory.'/key.pub', 'existing');

        self::assertSame(Command::FAILURE, $this->generate('secret'));
        self::assertStringContainsString('SSH keys already exist.', $this->output->fetch());
        self::assertSame('existing', file_get_contents($this->directory.'/key.pub'));
    }

    public function testItNeedsAPassphrase(): void
    {
        self::assertSame(Command::FAILURE, $this->generate(''));
        self::assertFileDoesNotExist($this->directory.'/key');
    }

    private function generate(string $passphrase): int
    {
        $command = new GenerateSshKeyCommand(new VanguardService($this->directory.'/key', $passphrase, 'https://vanguard.test/', '', false, new MockClock()));

        return $command(new SymfonyStyle(new ArrayInput([]), $this->output));
    }
}
