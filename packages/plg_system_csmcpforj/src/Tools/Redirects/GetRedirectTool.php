<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Redirects;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

final class GetRedirectTool extends AbstractTool
{
	use CoreAclTrait;
	use RedirectsTrait;

	public function getName(): string { return 'get_redirect'; }

	public function getDescription(): string
	{
		return 'One redirect from Components → Redirects by id: old URL, new URL, status code, status, hits, referer, '
			. 'comment and dates.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['id'],
			'properties'           => ['id' => ['type' => 'integer']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_redirect', 'see the redirects');

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->redirectRow($id);

		return $row === null ? ToolResult::error('No redirect with id ' . $id . '.') : ToolResult::json($row);
	}
}
