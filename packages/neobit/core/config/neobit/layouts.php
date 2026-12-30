<?php

/**
 * フレームワークの画面（操作ログ、CSV取り込みなど。どれも管理画面）が継承するレイアウトの既定の値。
 * アプリのconfig/neobit.phpのlayoutsの節で、アプリのレイアウトに差し替える。
 * レイアウトは、セクション title・content（必須）・content-width と、スタック head-extra・scripts を持つ。
 */
return [

    // 管理画面の画面が継承するレイアウト
    'admin' => 'neobit::layouts.plain',

];
