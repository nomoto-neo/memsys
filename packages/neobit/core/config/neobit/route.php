<?php

/**
 * URLの既定の値。アプリのconfig/neobit.phpのrouteの節に書いたキーが、これに優先する。
 */
return [

    // 管理画面の頭のURL（先頭と末尾の/は付けない）。/adminはURLを順に叩く攻撃で真っ先に狙われるので、
    // 既定もapp/adminにしている。管理画面のルートのファイルを読むFrameworkRoutes::admin()が、頭のURLに使い、
    // サイトのアクセス制限（RestrictSiteAccess）は、ここの下を制限の外にする。
    // 変えたら、サーバーでphp artisan neobit:basic-authを実行し、ベーシック認証の決まりをApache設定に組み込み直す。
    // robots.txtには書かない。誰でも読めるので、隠したURLを教えることになるため
    'admin_path' => 'app/admin',

];
