<?php

declare(strict_types=1);

namespace Drupal\Tests\webship\Functional;

use Drupal\Core\Test\TestSetupTrait;
use Drupal\Tests\webship\Traits\SiteTemplateFixtureTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Tests installing Webship from the command line.
 */
#[Group('webship')]
#[RequiresPhpExtension('pdo_sqlite')]
#[RunTestsInSeparateProcesses]
class CommandLineInstallTest extends TestCase {

  use SiteTemplateFixtureTrait;
  use TestSetupTrait;

  /**
   * The full path to the test site directory.
   *
   * @var string
   */
  private string $sitePath;

  /**
   * The Drupal root.
   *
   * @var string
   *
   * @see https://www.drupal.org/node/3574112
   */
  protected $root;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->root = dirname((new \ReflectionClass('Drupal'))->getFileName(), 3);
    $this->prepareDatabasePrefix();
    $this->sitePath = $this->root . '/' . $this->siteDirectory;

    mkdir($this->sitePath, recursive: TRUE);
    // Install the fixture site template instead of the curated ones.
    $this->writeSiteTemplatesFile($this->sitePath);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $file_system = new Filesystem();
    $file_system->chmod($this->sitePath, 0755);
    $file_system->remove($this->sitePath);

    parent::tearDown();
  }

  /**
   * Runs a command of core's dr script on the test site.
   *
   * @param string ...$arguments
   *   The command and its arguments.
   *
   * @return string
   *   The output of the command.
   */
  private function dr(string ...$arguments): string {
    $process = new Process([PHP_BINARY, '../vendor/bin/dr', ...$arguments], $this->root, [
      'DRUPAL_DEV_SITE_PATH' => $this->siteDirectory,
    ]);
    return $process->setTimeout(0)->mustRun()->getOutput();
  }

  /**
   * Asserts the state of the site after the installation.
   */
  private function assertPostInstallState(): void {
    // The administrator role should exist.
    $this->assertNotEmpty(json_decode($this->dr('config:get', 'user.role.administrator', '--format=json'), TRUE));

    // Confirm that there's no install profile, and that non-core extensions
    // are installed.
    $extensions = json_decode($this->dr('config:get', 'core.extension', '--format=json'), TRUE);
    $this->assertEmpty($extensions['profile'] ?? NULL);
    $contrib = array_filter(array_keys($extensions['module'] ?? []), fn (string $module): bool => !is_dir("$this->root/core/modules/$module"));
    $this->assertNotEmpty($contrib);

    // Confirm that Default Admin is the admin theme, Stark the default theme,
    // proving that the fixture site template was used.
    $theme = json_decode($this->dr('config:get', 'system.theme', '--format=json'), TRUE);
    $this->assertSame('default_admin', $theme['admin']);
    $this->assertSame('stark', $theme['default']);
  }

  /**
   * Tests installing with the install command of core.
   */
  public function testCoreInstallCommand(): void {
    $command = [
      PHP_BINARY,
      '../vendor/bin/dr',
      'install',
    ];
    $process = new Process($command, $this->root, [
      'DRUPAL_DEV_SITE_PATH' => $this->siteDirectory,
    ]);
    // Process uses a default timeout of 60 seconds: disable it.
    $process->setTimeout(0)->mustRun();
    $this->assertStringContainsString('Congratulations, you installed Webship!', $process->getErrorOutput());

    // The core install command write-protects the site directory.
    chmod($this->sitePath, 0755);

    $this->assertPostInstallState();
  }

}
