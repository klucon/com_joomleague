<?php
declare(strict_types=1);

namespace Joomleague\Component\Joomleague\Site\Service;

defined('_JEXEC') or die;

final class DirectoryPresentation
{
	public static function birthYear(object $person, mixed $mode, array $policies): ?string
	{
		if (!$policies) return null;
		$policies[] = ['person_birth_mode' => 'year'];
		[$allowed] = PersonDisclosure::restrict($mode, false, false, $policies);
		return $allowed === 'year' ? PersonDisclosure::apply($person, 'year', false, false)->birth_year : null;
	}

	public static function website(?string $url): string
	{
		$url = trim((string) $url);
		if (!filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')) return '';
		$parts = parse_url($url);
		if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
			|| !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)) return '';
		return $url;
	}

	public static function address(?string $metadata): string
	{
		$fields = json_decode((string) $metadata, true)['postal_address'] ?? null;
		if (!is_array($fields)) return '';
		$parts = [];
		foreach (['street', 'postal_code', 'city', 'region', 'country'] as $field) {
			if (is_string($fields[$field] ?? null) && trim($fields[$field]) !== '') $parts[] = trim($fields[$field]);
		}
		return implode(', ', $parts);
	}

	public static function image(?string $url, array $settings, string $kind): string
	{
		if (!$url) return '';
		$attrs = '';
		foreach (['width', 'height'] as $axis) {
			$dimension = (int) ($settings[$kind . '_' . $axis] ?? 0);
			if ($dimension > 0 && $dimension <= 8192) $attrs .= ' ' . $axis . '="' . $dimension . '"';
		}
		return '<img alt="" class="mw-100 object-fit-contain" loading="lazy" src="'
			. htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . $attrs . '>';
	}
}
