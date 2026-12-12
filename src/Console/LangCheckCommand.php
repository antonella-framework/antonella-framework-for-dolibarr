<?php

namespace Antonella\Dolibarr\Console;

use Antonella\Dolibarr\I18n\LangIssue;
use Antonella\Dolibarr\I18n\LangRepository;
use Antonella\Dolibarr\I18n\LangValidator;

final class LangCheckCommand
{
	public function run(string $moduleRoot, array $options = []): int
	{
		$locale = isset($options['locale']) && is_string($options['locale']) ? $options['locale'] : null;
		$repository = new LangRepository($moduleRoot);
		$issues = (new LangValidator())->validate($repository, $locale);

		$errors = count(array_filter($issues, static fn (LangIssue $issue) => $issue->isError()));
		$warnings = count($issues) - $errors;

		print "Language check: ".$repository->moduleKey()."\n";
		print "Default locale: ".$repository->defaultLocale()."; locales: ".implode(', ', $repository->locales())."\n";

		foreach ($issues as $issue) {
			$color = $issue->isError() ? '31' : '33';
			print "\033[{$color}m".$issue->format()."\033[0m\n";
		}

		if (!$issues) {
			print "\033[32mNo language issues detected.\033[0m\n";
			return 0;
		}

		$message = "{$errors} error(s), {$warnings} warning(s).";
		print ($errors ? "\033[31m" : "\033[33m").$message."\033[0m\n";
		return $errors ? 1 : 0;
	}
}
