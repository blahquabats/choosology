<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SiteConfigTest extends TestCase
{
	use RestoresEnvironment;

	protected function tearDown(): void
	{
		putenv('CHOOSOLOGY_ENV');
		putenv('CHOOSOLOGY_CONFIG_FILE');
		choosology_config(true);
	}

	public function testServerConfigPathIsOutsideAppDirAndNamedAfterIt(): void
	{
		putenv('CHOOSOLOGY_CONFIG_FILE');
		$app = choosology_app_dir();
		$expected = dirname($app) . DIRECTORY_SEPARATOR . 'choosology-config' . DIRECTORY_SEPARATOR . basename($app) . '.php';
		$this->assertSame($expected, choosology_server_config_path());
		$this->assertStringStartsNotWith($app . DIRECTORY_SEPARATOR, choosology_server_config_path());
	}

	public function testServerConfigFileIsLoaded(): void
	{
		$file = tempnam(sys_get_temp_dir(), 'chcfg');
		file_put_contents($file, "<?php return ['env' => 'staging', 'staging_key' => 'abc'];");
		putenv('CHOOSOLOGY_CONFIG_FILE=' . $file);
		choosology_config(true);
		$cfg = choosology_config();
		$this->assertSame('abc', $cfg['staging_key']);
		unlink($file);
	}

	public function testUnknownEnvIsTreatedAsDev(): void
	{
		putenv('CHOOSOLOGY_ENV=prod-ish');
		$this->assertSame('dev', choosology_env());
		$this->assertFalse(choosology_is_production());
	}

	public function testProductionMailIsUnchanged(): void
	{
		putenv('CHOOSOLOGY_ENV=production');
		$r = choosology_mail_route('reader@example.com', 'Hi', 'Body');
		$this->assertSame(array('to' => 'reader@example.com', 'subject' => 'Hi', 'body' => 'Body'), $r);
	}

	public function testNonProductionMailIsRedirectedOrDropped(): void
	{
		$file = tempnam(sys_get_temp_dir(), 'chcfg');
		file_put_contents($file, "<?php return ['mail_redirect_to' => 'me@example.com'];");
		putenv('CHOOSOLOGY_CONFIG_FILE=' . $file);
		putenv('CHOOSOLOGY_ENV=staging');
		choosology_config(true);
		$cfg = choosology_config();
		$r = choosology_mail_route('reader@example.com', 'Hi', 'Body');
		if (($cfg['mail_redirect_to'] ?? '') === 'me@example.com') {
			$this->assertSame('me@example.com', $r['to']);
			$this->assertStringContainsString('reader@example.com', $r['subject']);
		}
		$this->assertNotSame('reader@example.com', $r['to'] ?? null);
		unlink($file);
	}
}
