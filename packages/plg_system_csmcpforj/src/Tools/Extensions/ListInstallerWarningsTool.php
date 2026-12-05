<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Extensions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

/**
 * Extensions → Warnings: com_installer's Warnings model (uploads switched
 * off, temp folders not writable, low memory, upload/post size limits).
 */
final class ListInstallerWarningsTool extends AbstractTool
{
	use CoreAclTrait;

	public function getName(): string { return 'list_installer_warnings'; }

	public function getDescription(): string
	{
		return 'List the installer warnings (Extensions → Warnings): PHP settings that stop extensions installing, such as '
			. 'file uploads off, an unwritable temp folder, low memory or small upload / post size limits.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_installer', 'see the installer warnings');

		$this->app()->getLanguage()->load('com_installer', JPATH_ADMINISTRATOR);

		$warnings = array_map(static fn (array $w): array => [
			'message'     => trim(strip_tags((string) $w['message'])),
			'description' => trim(strip_tags((string) $w['description'])),
		], (array) $this->getModel('com_installer', 'Warnings')->getItems());

		return ToolResult::json([
			'count'    => count($warnings),
			'warnings' => $warnings,
			'php'      => [
				'file_uploads'        => (bool) ini_get('file_uploads'),
				'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
				'post_max_size'       => (string) ini_get('post_max_size'),
				'memory_limit'        => (string) ini_get('memory_limit'),
			],
		]);
	}
}
