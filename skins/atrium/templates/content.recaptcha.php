{*
 * CubeCart v6 — Atrium skin
 * License:  GPL-3.0 https://www.gnu.org/licenses/quick-guide-gplv3.html
 *
 * Captcha dispatcher. $RECAPTCHA is the store's `recaptcha` config value,
 * assigned by GUI::recaptchaRequired(). Mode 3 (invisible) is not handled here —
 * it renders from content.recaptcha.head.php instead.
 *
 * ⚠ $ga_fid must be passed by the caller: it is appended to every element id and
 * JS callback name so several widgets can coexist on one page. Omit it and
 * element.recaptcha.php renders nothing at all, while hCaptcha/Turnstile widgets
 * collide on id and callback name — in both cases no token, and the form is
 * rejected with "The verification code was incorrect."
 *
 * defer=true is for a widget that starts out hidden (the footer newsletter box,
 * the exit popup). The provider's script is then left out of the page and the
 * caller fetches it when the widget is wanted, with ccCaptchaLoad() from
 * js/src/60-newsletter.js. A form the page is for (contact, register, checkout,
 * reviews) does not pass it, so its widget is there from the start (#4798).
 *}
{if in_array($RECAPTCHA, array('2','4','5'))}
<div class="cc-captcha">
   {if $RECAPTCHA=='2'}
   {include file='templates/element.recaptcha.php' ga_fid=$ga_fid defer=$defer|default:false}
   {elseif $RECAPTCHA=='4'}
   {include file='templates/element.hcaptcha.php' ga_fid=$ga_fid defer=$defer|default:false}
   {elseif $RECAPTCHA=='5'}
   {include file='templates/element.turnstile.php' ga_fid=$ga_fid defer=$defer|default:false}
   {/if}
</div>
{/if}
