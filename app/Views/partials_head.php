<?php helper('url'); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,interactive-widget=resizes-content">
<meta name="theme-color" content="#0f4c81">
<meta name="color-scheme" content="light dark">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Urban Guard">
<meta name="format-detection" content="telephone=no">
<meta name="ug-base" content="/">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/icons/ug-192-any.png">
<link rel="apple-touch-icon" href="/icons/ug-192-any.png">
<link rel="stylesheet" href="<?= aset('/assets/css/ug.css') ?>">
<script>/* tema sebelum render pertama (cegah kilat putih saat malam) */
(function(){try{var m=localStorage.getItem('ug_tema')||'auto',j=new Date(new Date().toLocaleString('en-US',{timeZone:'Asia/Jakarta'})).getHours(),d=m==='dark'||(m==='auto'&&(j>=18||j<6||(window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)));document.documentElement.dataset.theme=d?'dark':'light'}catch(e){}})();</script>
