<?php
declare(strict_types=1);

/**
 * For tests that change CHOOSOLOGY_* environment settings: puts back what was there before,
 * so the tests that run after them still find their database and folders.
 */
trait RestoresEnvironment
{
	/** @var array<string,string> */
	private array $environmentBefore = array();

	/** @before */
	protected function rememberEnvironment(): void
	{
		$this->environmentBefore = self::choosologyEnvironment();
	}

	/** @after */
	protected function restoreEnvironment(): void
	{
		foreach (array_keys(self::choosologyEnvironment()) as $name) {
			putenv($name);
		}
		foreach ($this->environmentBefore as $name => $value) {
			putenv("$name=$value");
		}
	}

	/** @return array<string,string> */
	private static function choosologyEnvironment(): array
	{
		return array_filter(getenv(), static fn($name) => str_starts_with((string) $name, 'CHOOSOLOGY_'), ARRAY_FILTER_USE_KEY);
	}
}
