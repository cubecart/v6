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
{if isset($DISPLAY_ALL_TRANSACTIONS)}
<div id="logs" class="tab_content">
  {if isset($ALL_TRANSACTIONS)}<div class="right"><a href="?_g=maintenance&emptyTransLogs=true&redir=transactions" class="button delete" title="{$LANG.notification.confirm_continue}">{$LANG.maintain.clear_log}</a></div>{/if}
  <h3>{$LANG.orders.title_transaction_logs}</h3>
  <form action="{$VAL_SELF}" class="ignore-dirty" method="post">
	<div class="cc-inline">
	  <input type="text" name="search" class="textbox"> <input type="submit" value="{$LANG.common.search}" class="mini_button">
	</div>
	
  </form>
  <table class="cc-rows">
	<thead>
	  <tr>
		<td width="120">{$THEAD.cart_order_id}</td>
		<td width="70">{$THEAD.amount}</td>
		<td width="120">{$THEAD.gateway}</td>
		<td>{$THEAD.date}</td>
	  </tr>
	</thead>
	<tbody>
	{if isset($ALL_TRANSACTIONS)}
	  {foreach from=$ALL_TRANSACTIONS item=transaction}
	  <tr>
		<td class="r-title"><a href="{$transaction.link}" title="{$LANG.orders.title_transaction_view}">{$transaction.{$CONFIG.oid_col}|default:$transaction.order_id}</a></td>
		<td class="r-side">{$transaction.amount}</td>
		<td class="r-meta">{$transaction.gateway}</td>
		<td class="r-meta">{$transaction.time}</td>
	  </tr>
	  {/foreach}
	{else}
	  <tr>
		<td colspan="4" align="center"><strong>{$LANG.form.none}</strong></td>
	  </tr>
	{/if}
	</tbody>
  </table>
  <div class="pagination">
	<span><strong>{number_format($TOTAL_RESULTS|default:0)}</strong></span>
	{$PAGINATION}
  </div>
</div>
{/if}


<div id="log" class="tab_content">
<h3>{$TRANSACTION_LOGS_TITLE}</h3>
	{if $ORDER_TRANSACTIONS}
  <table class="cc-rows">
	<thead>
	  <tr>
		<td nowrap="nowrap">{$LANG.orders.transaction_id}</td>
		<td nowrap="nowrap">{$LANG.common.status}</td>
		<td nowrap="nowrap">{$LANG.common.amount}</td>
		<td nowrap="nowrap">{$LANG.orders.gateway_name}</td>
		<td nowrap="nowrap">{$LANG.common.date_time}</td>
		<td>{$LANG.common.notes}</td>
	  </tr>
	</thead>
	<tbody>
	  {if $ORDER_TRANSACTIONS}{foreach from=$ORDER_TRANSACTIONS item=transaction}
	  <tr>
		<td class="r-title"><!--<a href="{$transaction.link}">{$transaction.order_id}</a><br>-->{$transaction.trans_id}</td>
		<td style="text-align:center" class="r-status">{$transaction.status}</td>
		<td style="text-align:center" class="r-side">{$transaction.amount}</td>
		<td style="text-align:center" class="r-meta">{$transaction.gateway}</td>
		<td style="text-align:center" class="r-meta">{$transaction.time}</td>
		<td class="r-text">{$transaction.notes}</td>
	  </tr>
	  {/foreach}
	  {/if}
	</tbody>
  </table>
	{else}
	<p>&mdash; {$LANG.common.none} &mdash;</p>
	{/if}
</div>
