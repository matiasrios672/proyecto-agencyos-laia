@props(['preheader' => null])
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ \App\Support\Brand::company() }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
@media only screen and (max-width: 640px) {
.inner-body, .footer { width: 100% !important; }
.body { padding: 0 !important; }
.brandbar { padding: 24px 22px 0 !important; }
.hero-cell { padding: 24px 22px 28px !important; }
.hero-title { font-size: 28px !important; line-height: 34px !important; }
.content-cell { padding: 20px 22px 32px !important; }
.footer-cell { padding: 18px 22px 26px !important; }
.button { display: block !important; text-align: center !important; }
.stat-value { font-size: 30px !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>
{{-- Texto que la bandeja de entrada muestra al lado del asunto. --}}
@if ($preheader)
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#eef0f7;">{!! $preheader !!}{!! str_repeat('&#8199;&#847; ', 60) !!}</div>
@endif

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}

{!! $cta ?? '' !!}

{!! $closing ?? '' !!}
</td>
</tr>
{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
