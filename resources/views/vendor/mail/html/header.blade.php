@props(['url'])
<tr>
<td class="header" align="center">
<table class="header-bar" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#5b3a1c">
<tr>
<td class="header-cell" align="center" bgcolor="#5b3a1c">
<a href="{{ $url }}" class="wordmark" style="display: inline-block;">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
