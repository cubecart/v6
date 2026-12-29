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
<form action="{$VAL_SELF}" id="edit_phrases" method="post">
   {if isset($LANGUAGES)}
   <div id="lang_list" class="tab_content">
      <h3>{$LANG.translate.title_installed_languages}</h3>
      <table class="cc-rows">
         <thead>
         <tr>
            <th>{$LANG.common.status}</th>
            <th>{$LANG.settings.default_language}</th>
            <th>{$LANG.common.language}</th>
            <th>{$LANG.common.version}</th>
            <th>{$LANG.common.domain} *</th>
            <th>{$LANG.form.action}</th>
         </tr>
         </thead>
         <tbody>
         {foreach from=$LANGUAGES item=language}
         <tr>
            <td style="text-align:center" class="r-toggle r-label"><input type="checkbox" name="status[{$language.code}]" id="status_{$language.code}" value="1" class="check_lang"{if $language.status} checked="checked"{/if}></td>
            <td style="text-align:center" class="r-toggle r-label"><input type="radio" name="default_language" value="{$language.code}" class="check-default" rel="status_{$language.code}"{if $language.is_default} checked="checked"{/if}></td>
            <td class="r-title"><a href="{$language.edit}">{$language.title}</a></td>
            <td class="r-meta r-label">{$language.version}{if $language.upgrade_available} &rarr; <strong>{$language.api_version}</strong>{/if}</td>
            <td class="r-field r-wide r-label"><input type="text" class="textbox" name="domain[{$language.code}]" style="max-width: 240px" placeholder="e.g. {$language.placeholder}" value="{$language.domain}"></td>
            <td class="actions r-actions">
               {if $language.upgrade_available}<a href="{$language.upgrade_url}" title="{$LANG.maintain.upgrade_now}"><i class="fa fa-arrow-up" title="{$LANG.maintain.upgrade_now}"></i></a>{/if}
               <a href="{$language.edit}" title="{$LANG.common.edit}"><i class="fa fa-pencil-square-o" title="{$LANG.common.edit}"></i></a>
               {if !empty($language.revert_url)}<a href="{$language.revert_url}" class="confirm" title="{$language.revert_confirm|escape:'html'}"><i class="fa fa-undo" title="{$LANG.translate.revert_language}"></i></a>{/if}
               <a href="{$language.delete}" class="delete" title="{$LANG.notification.confirm_delete}"><i class="fa fa-trash" title="{$LANG.common.delete}"></i></a>
            </td>
         </tr>
         {/foreach}
         </tbody>
         </table>
         <p>* {$LANG.settings.domain_doc_root}</p>
      {include file='templates/element.hook_form_content.php'}
      <div class="form_control">
         <input type="hidden" name="previous-tab" id="previous-tab" value="">
         <input type="submit" name="save" value="{$LANG.common.save}">
      </div>
   </div>
   {elseif !$DISPLAY_EDITOR && !$DISPLAY_EXPORT}
   <div id="lang_list" class="tab_content">
   <h3>{$LANG.translate.title_installed_languages}</h3>
   <p>{$LANG.common.none}</p>
   </div>
   {/if}
   {if isset($AVAILABLE_LANGUAGES) && count($AVAILABLE_LANGUAGES) > 0}
   <div id="lang_available" class="tab_content">
      <h3>{$LANG.translate.title_available_languages}</h3>
      <table>
         <thead>
         <tr>
            <th>{$LANG.common.language}</th>
            <th>{$LANG.common.version}</th>
            <th>{$LANG.form.action}</th>
         </tr>
         </thead>
         <tbody>
         {foreach from=$AVAILABLE_LANGUAGES item=avail}
         <tr>
            <td>{$avail.name} ({$avail.code})</td>
            <td>{$avail.version}</td>
            <td class="actions text-center">
               <a href="{$avail.install_url}" title="{$LANG.common.install}"><i class="fa fa-plus-circle" title="{$LANG.common.install}"></i></a>
            </td>
         </tr>
         {/foreach}
         </tbody>
      </table>
   </div>
   {/if}
   {if $DISPLAY_EDITOR}
   <div class="tab_content" id="general">
      <h3>{$EDIT_TITLE}</h3>
      {if $SHOW_SEARCH}
         <fieldset>
            <legend>{$LANG.translate.search_phrases}</legend>
            <div><input type="text" class="textbox" name="lang_groups_search_phrase" value="{$SEARCH_PHRASE}" /> <input type="submit" value="{$LANG.common.go}" name="go" class="update tiny">{if !empty($SEARCH_PHRASE)} <a href="?_g=settings&node=language&language={$SEARCH_LANG}">{$LANG.common.reset}</a>{/if}</div>
         </fieldset>
         {if isset($SEARCH_HITS) && count($SEARCH_HITS)>0}
         <p>{$LANG.translate.phrases_found}</p>
         <table class="collapsed">
            <tr>
               <th class="thead text-left" nowrap="nowrap">{$LANG.translate.language_group_edit}</th>
               <th class="thead text-left">{$LANG.common.key}</th>
               <th class="thead text-left">{$LANG.common.phrase}</th>
            </tr>
         {foreach from=$SEARCH_HITS item=hit key=group}
            {if !empty($SEARCH_HITS[$group])}
               {foreach $hit as $desc}
               <tr{if $desc@last} style="border-bottom: 1px solid #c5c5c5"{/if}>
                  {if $desc@first}
               <td valign="top" rowspan="{count($SEARCH_HITS[$group])}" class="thead vertical" title="{$SEARCH_PHRASE_TITLES[$group]}">{$SEARCH_PHRASE_GROUPS[$group]}</td>
                  {/if}
               <td width="150px" valign="top"><a href="?_g=settings&node=language&language={$SEARCH_LANG}&type={$group}&key={$desc@key}">{$desc@key}</a></td>
               <td>{$desc}</td>
            </tr>
               {/foreach}
            {/if}
         {/foreach}
         </table>
         {elseif isset($SEARCH_HITS)}
         <p>{sprintf($LANG.translate.no_phrases_found,$SEARCH_PHRASE)}</p>
         {/if}
      {/if}
      {if $SECTIONS}
      <fieldset>
         <legend>{$LANG.translate.language_group_edit}</legend>
         <div>
            <select name="type" class="textbox update_form required">
               <option value="">{$LANG.form.please_select}</option>
               {foreach from=$SECTIONS item=section}
               <option value="{$section.name}" {$section.selected}>{$section.description}</option>
               {/foreach}
               <optgroup label="{$LANG.navigation.nav_modules}">
                  {foreach from=$MODULES item=module}
                  <option value="{$module.path}" {$module.selected}>{$module.name}</option>
                  {/foreach}
               </optgroup>
            </select>
         </div>
      </fieldset>
      {/if}
      {if isset($BACK)}
      <a href="{$BACK}">&laquo; {$LANG.common.back}</a>
      {/if}
      {if isset($STRINGS)}
      <fieldset>
         <legend>{$STRING_TYPE}</legend>
         <table class="phrases">
            {foreach from=$STRINGS item=string}
            <tr id="row_{$string.name}">
               <td class="phrase_row" rel="string_{$string.name}">
                  <label for="string_{$string.name}">{$string.name}</label>
                  <input type="hidden" id="defined_{$string.name}" value="{$string.defined}">
                  {if $string.multiline}
                  <textarea id="string_{$string.name}" name="string[{$string.type}][{$string.name}]" class="textbox editable_phrase" rel="{$string.name}" disabled="disabled" autocomplete="one-time-code">{$string.value}</textarea>
                  {else}
                  <input type="text" id="string_{$string.name}" name="string[{$string.type}][{$string.name}]" value="{$string.value}" class="textbox editable_phrase" rel="{$string.name}" disabled="disabled" autocomplete="one-time-code">
                  {/if}
                  <i class="fa fa-pencil-square-o" title="{$LANG.common.edit}"></i>
               </td>
               <td class="actions">
                  {if $string.placeholders}<a href="javascript: alert('`{$string.name}`: {$string.placeholders}'); void(0);" id="placeholder_{$string.name}" title="`{$string.name}`: {$string.placeholders}"><i class="fa fa-info-circle"></i></a>{/if}
                  <input type="hidden" id="default_{$string.name}" value="{$string.default}">
                  <a href="#" class="revert" id="revert_{$string.name}" rel="{$string.name}" title="{$LANG.common.revert}"><i class="fa fa-clock-o"></i></a>
               </td>
            </tr>
            {/foreach}
         </table>
      </fieldset>
      {/if}
      <div>
         <input type="hidden" name="previous-tab" id="previous-tab" value="">
         <input type="submit" name="save" value="{$LANG.common.save}">
      </div>
   </div>
   {/if}
   {if isset($DISPLAY_EXPORT)}
   <div class="tab_content" id="merge">
      <h3>{$LANG.translate.merge_db_file}</h3>
      <fieldset>
         <legend>{$LANG.catalogue.title_import_options}</legend>
         <div>
            <label for="export_opt_replace">{$LANG.translate.replace_original} ({$REPLACE_OPTION}.xml)</label>
            <span><input type="checkbox" name="export_opt[replace]" id="export_opt_replace" value="1"></span>
         </div>
      </fieldset>
   </div>
   {if isset($PLUGIN_TABS)}
   {foreach from=$PLUGIN_TABS item=tab}
      {$tab}
   {/foreach}
  {/if}
   {include file='templates/element.hook_form_content.php'}
   <div class="form_control">
      <input type="submit" name="export" value="{$LANG.common.export}">
   </div>
   {/if}

</form>