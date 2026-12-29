{*
 * CubeCart v6
 * ========================================
 * CubeCart is a registered trade mark of CubeCart Limited
 * Copyright CubeCart Limited 2026. All rights reserved.
 * UK Private Limited Company No. 5323904
 * ========================================
 * Web:   https://www.cubecart.com
 * Email:  hello@cubecart.com
 * License:  GPL-3.0 https://www.gnu.org/licenses/quick-guide-gplv3.html
 *}
{if isset($ADMIN_LOGS)}
<div id="logs_admin" class="tab_content">
  <h3>{$LANG.settings.title_logs_access_admin}</h3>
  <table class="cc-rows">
	<thead>
	  <tr>
		<td nowrap="nowrap">{$THEAD_ADMIN.username}</td>
		<td nowrap="nowrap">{$THEAD_ADMIN.date}</td>
		<td nowrap="nowrap">{$THEAD_ADMIN.ip_address}</td>
		<td nowrap="nowrap">{$THEAD_ADMIN.success}</td>
	  </tr>
	</thead>
	<tbody>
	{foreach from=$ADMIN_LOGS item=log}
	  <tr>
		<td class="r-title">{$log.username}</td>
		<td class="r-meta">{$log.date}</td>
		<td class="r-meta"><a href="http://whois.domaintools.com/{$log.ip_address}" target="_blank">{$log.ip_address}</a></td>
		<td class="text-center r-side">{if $log.success eq 'Y'}<i class="fa fa-check-circle log-success-yes" title="{$LANG.common.yes}"></i>{else}<i class="fa fa-times-circle log-success-no" title="{$LANG.common.no}"></i>{/if}</td>
	  </tr>
	{/foreach}
	</tbody>
  </table>
  <div class="pagination">{$PAGINATION_ADMIN_ACCESS}</div>
</div>
{/if}

{if isset($ADMIN_ACTIVITY)}
<div id="logs_activity" class="tab_content">
  <div class="right"><a href="?_g=maintenance&clearLogs=true&redir=adminlogs" class="button delete" title="{$LANG.notification.confirm_continue}">{$LANG.maintain.clear_log}</a></div>
  <h3>{$LANG.settings.title_logs_activity_admin}</h3>
  <table class="cc-rows">
	<thead>
	  <tr>
		<td>{$THEAD_ACTIVITY.username}</td>
		<td>{$LANG.common.name}</td>
		<td>{$THEAD_ACTIVITY.description}</td>
		<td>{$LANG.common.item}</td>
		<td>{$THEAD_ACTIVITY.date}</td>
		<td width="100">{$THEAD_ACTIVITY.ip_address}</td>
	  </tr>
	</thead>
	<tbody>
	{foreach from=$ADMIN_ACTIVITY item=log}
	  <tr>
		<td class="r-meta">{$log.admin.username}</td>
		<td class="r-meta">{$log.admin.name}</td>
		<td class="r-title">{$log.description}</td>
		<td class="r-meta r-line">
		{if !empty($log.item_name)}
		<a href="{$log.item_link}">{$log.item_name}</a>
		{/if}
		</td>
		<td class="text-center r-meta">{$log.date}</td>
		<td class="r-meta"><a href="http://whois.domaintools.com/{$log.ip_address}" target="_blank">{$log.ip_address}</a></td>
	  </tr>
	{/foreach}
	</tbody>
  </table>
  <div class="pagination">{$PAGINATION_ADMIN_ACTIVITY}</div>
</div>
{/if}

{if isset($CUSTOMER_ACTIVITY)}
<div id="logs_customer" class="tab_content">
  <h3>{$LANG.settings.title_logs_access_customer}</h3>
  <table class="cc-rows">
	<thead>
	  <tr>
		<td nowrap="nowrap">{$THEAD_CUSTOMER.username}</td>
		<td nowrap="nowrap">{$THEAD_CUSTOMER.date}</td>
		<td nowrap="nowrap">{$THEAD_CUSTOMER.ip_address}</td>
		<td nowrap="nowrap">{$THEAD_CUSTOMER.success}</td>
	  </tr>
	</thead>
	<tbody>
	  {foreach from=$CUSTOMER_ACTIVITY item=log}
	  <tr>
		<td class="r-title">{$log.username}</td>
		<td class="r-meta">{$log.date}</td>
		<td class="r-meta"><a href="http://whois.domaintools.com/{$log.ip_address}" target="_blank">{$log.ip_address}</a></td>
		<td class="text-center r-side">{if $log.success eq 'Y'}<i class="fa fa-check-circle log-success-yes" title="{$LANG.common.yes}"></i>{else}<i class="fa fa-times-circle log-success-no" title="{$LANG.common.no}"></i>{/if}</td>
	  </tr>
	  {/foreach}
	</tbody>
  </table>
  <div class="pagination">{$PAGINATION_CUSTOMER}</div>
</div>
{/if}