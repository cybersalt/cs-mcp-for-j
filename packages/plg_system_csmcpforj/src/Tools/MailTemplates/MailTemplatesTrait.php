<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\MailTemplates;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\Component\Mails\Administrator\Helper\MailsHelper;
use Joomla\Database\ParameterType;

/**
 * System → Mail Templates (com_mails). Each template has a default row
 * (language "") whose subject and body are language keys, and one row per
 * language someone customised, with real text. Joomla sends the language's
 * row when there is one, else the translated default.
 */
trait MailTemplatesTrait
{
	use CoreAclTrait;

	/** Template options that are safe to read and set here (SMTP login details stay in the admin). */
	private static array $mtParams = ['alternative_mailconfig', 'mailfrom', 'fromname', 'replyto', 'replytoname', 'copyto',
		'disable_htmllayout', 'htmllayout', 'disable_logofile'];

	private function mtRows(string $templateId): array
	{
		$db = $this->db;

		return $db->setQuery(
			$db->getQuery(true)->select('*')->from($db->quoteName('#__mail_templates'))
				->where($db->quoteName('template_id') . ' = :id')->bind(':id', $templateId)
		)->loadAssocList('language');
	}

	private function mtExtension(string $templateId): string
	{
		return (string) strtok($templateId, '.');
	}

	/** The default row's subject/body keys, translated for a language. */
	private function mtTranslate(string $templateId, string $text, string $language): string
	{
		MailsHelper::loadTranslationFiles($this->mtExtension($templateId), $language !== '' ? $language : 'en-GB');

		return Text::_($text);
	}

	/** @return array<string, string> Content languages a template can be customised for. */
	private function mtLanguages(): array
	{
		$out = [];

		foreach (LanguageHelper::getContentLanguages([0, 1]) as $code => $language) {
			$out[$code] = (string) $language->title;
		}

		return $out;
	}

	private function mtParamsOut(?string $json): array
	{
		$params = json_decode((string) $json, true) ?: [];
		$out    = array_intersect_key($params, array_flip(self::$mtParams));

		if (isset($params['tags'])) {
			$out['tags'] = $params['tags'];
		}

		return $out;
	}
}
