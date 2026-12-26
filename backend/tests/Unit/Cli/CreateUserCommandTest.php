<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Auth\Role;
use Gradmesser\Auth\UserAdministration;
use Gradmesser\Cli\CreateUserCommand;
use Gradmesser\Repository\UserRepository;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CreateUserCommandTest extends TestCase
{
    private UserRepository $users;
    private string $output = '';
    /** @var list<string> */
    private array $inputs = [];
    /** @var list<string> */
    private array $prompts = [];

    protected function setUp(): void
    {
        $this->users = new UserRepository(TestDatabase::create(), FixedClock::at('2027-03-14T15:00:00Z'));
    }

    public function testCreatesRecorderWithoutAskingForPassword(): void
    {
        $exit = $this->execute(['--role=recorder', '--name=Vater']);

        self::assertSame(0, $exit);
        self::assertSame([], $this->prompts);
        self::assertStringContainsString('Angelegt: Vater (recorder), Nummer 1.', $this->output);
        self::assertSame('Vater', $this->users->findByRole(Role::Recorder)[0]->displayName ?? null);
    }

    public function testCreatesAdminAfterPasswordTwice(): void
    {
        $this->inputs = ['ein-langes-testpasswort', 'ein-langes-testpasswort'];

        $exit = $this->execute(['--name=Sohn', '--role=admin']);

        self::assertSame(0, $exit);
        self::assertSame(['Passwort (mindestens 8 Zeichen): ', 'Passwort wiederholen: '], $this->prompts);
        self::assertStringContainsString('Angelegt: Sohn (admin)', $this->output);
        self::assertStringNotContainsString('ein-langes-testpasswort', $this->output);
    }

    public function testDifferentPasswordsCreateNothing(): void
    {
        $this->inputs = ['ein-langes-testpasswort', 'ein-anderes-passwort'];

        self::assertSame(1, $this->execute(['--role=admin', '--name=Sohn']));
        self::assertStringContainsString('stimmen nicht überein', $this->output);
        self::assertSame([], $this->users->findByRole(Role::Admin));
    }

    public function testShortPasswordIsReported(): void
    {
        $this->inputs = ['kurz', 'kurz'];

        self::assertSame(1, $this->execute(['--role=admin', '--name=Sohn']));
        self::assertStringContainsString('mindestens 8', $this->output);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'nichts' => [[]];
        yield 'ohne Name' => [['--role=admin']];
        yield 'ohne Rolle' => [['--name=Vater']];
        yield 'unbekannte Rolle' => [['--role=gast', '--name=Vater']];
        yield 'unbekanntes Argument' => [['--role=recorder', '--name=Vater', '--password=geheim']];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testInvalidArgumentsShowUsage(array $arguments): void
    {
        self::assertSame(2, $this->execute($arguments));
        self::assertStringContainsString(CreateUserCommand::USAGE, $this->output);
    }

    /**
     * @param list<string> $arguments
     */
    private function execute(array $arguments): int
    {
        $command = new CreateUserCommand(
            new UserAdministration($this->users, AppHarness::fastHasher()),
            function (string $prompt): string {
                $this->prompts[] = $prompt;

                return array_shift($this->inputs) ?? '';
            },
            function (string $text): void {
                $this->output .= $text;
            },
        );

        return $command->run($arguments);
    }
}
