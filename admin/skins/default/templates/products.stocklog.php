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
<div id="stock_log" class="tab_content">
<h3>{$LANG.catalogue.stock_log_title}</h3>

{* Names, codes and notes are held already encoded by the forms that saved them: a product called Ben & Jerry's is
   stored with the codes for the ampersand and the apostrophe. The last argument of escape (false) keeps those from
   being encoded a second time, and still encodes text that arrived another way (an import, the API). *}
<form action="{$VAL_SELF}" method="post" class="stocklog-filter ignore-dirty">
  <input type="hidden" name="filter_submit" value="1">
  {if $FILTER.product_id}
  <span class="stocklog-pinned">{$LANG.common.product}: <strong>{$FILTER.product_name|escape:'html':'UTF-8':false}</strong></span>
  {else}
  <input type="text" name="q" class="textbox q" placeholder="{$LANG.catalogue.stock_log_search}" value="{$FILTER.q|escape:'html':'UTF-8':false}">
  {/if}
  <select name="source" class="textbox">
    {foreach from=$SOURCE_OPTIONS item=opt}
    <option value="{$opt.value}"{if $opt.value eq $FILTER.source} selected="selected"{/if}>{$opt.label}</option>
    {/foreach}
  </select>
  <label for="stocklog_from">{$LANG.catalogue.stock_log_from}</label>
  <input type="date" name="date_from" id="stocklog_from" class="textbox" value="{$FILTER.date_from|escape:'html'}">
  <label for="stocklog_to">{$LANG.catalogue.stock_log_to}</label>
  <input type="date" name="date_to" id="stocklog_to" class="textbox" value="{$FILTER.date_to|escape:'html'}">
  <input type="submit" value="{$LANG.common.go}" class="tiny">
  {if $FILTER.active}<a href="?_g=products&amp;node=stocklog&amp;reset_filter=1">{$LANG.common.reset}</a>{/if}
</form>

{if isset($STOCK_LOG)}
<table class="stocklog cc-rows">
  <thead>
    <tr>
      <td width="150">{$LANG.common.date}</td>
      <td>{$LANG.common.product}</td>
      <td width="70" class="text-center">{$LANG.catalogue.stock_log_change}</td>
      <td width="80" class="text-center">{$LANG.catalogue.stock_log_after}</td>
      <td width="110">{$LANG.catalogue.stock_log_source}</td>
      <td width="110">{$LANG.common.order_id}</td>
      <td>{$LANG.common.notes}</td>
    </tr>
  </thead>
  <tbody>
  {foreach from=$STOCK_LOG item=entry}
    <tr>
      <td class="stocklog-time r-meta">{$entry.time}</td>
      <td class="r-title">
        {if $entry.product_gone}
        <span class="stocklog-gone">{$entry.product_name|escape:'html':'UTF-8':false}</span>
        {else}
        <a href="?_g=products&amp;node=index&amp;action=edit&amp;product_id={$entry.product_id}">{$entry.product_name|escape:'html':'UTF-8':false}</a>
        {if $entry.product_code} <small>({$entry.product_code|escape:'html':'UTF-8':false})</small>{/if}
        {/if}
        {if $entry.variant}<br><small class="stocklog-variant">{$entry.variant|escape:'html':'UTF-8':false}</small>{/if}
      </td>
      <td class="text-center r-side"><span class="stocklog-change stocklog-change--{$entry.change_class}">{$entry.change}</span></td>
      <td class="text-center r-meta" data-label="{$LANG.catalogue.stock_log_after}">{$entry.stock_after}</td>
      <td class="r-meta"><span class="errorlog-badge errorlog-badge--gray">{$entry.source_label}</span></td>
      <td class="r-meta" data-label="{$LANG.common.order_id}">{if $entry.cart_order_id}<a href="?_g=orders&amp;action=edit&amp;order_id={$entry.cart_order_id|escape:'url'}">{$entry.cart_order_id|escape:'html'}</a>{else}&mdash;{/if}</td>
      <td class="stocklog-note r-text">
        {$entry.note|escape:'html':'UTF-8':false}
        {if $entry.admin}<br><small>{$entry.admin|escape:'html':'UTF-8':false}</small>{/if}
      </td>
    </tr>
  {/foreach}
  </tbody>
</table>
<div class="pagination">{$PAGINATION}</div>
{else}
<p>{$LANG.form.none}</p>
{/if}
</div>
