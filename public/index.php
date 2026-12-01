<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Neobit\Core\Http\PublicFiles;

define('LARAVEL_START', microtime(true));

// IPブロックとアクセス制限を、Laravelを起動する前に判断する（Neobit\Core\Security\Gatekeeper）。
// 止めるときは、ここで応答を返して終わる。見張りのファイルが無ければ、後ろのLaravelが判断する。
// 古い.phpと同じ場所で動くので、変数の名前はneobitで始めて、ぶつからないようにする
define('NEOBIT_GATEKEEPER_STATE', __DIR__.'/../storage/app/gatekeeper/state.json');
if (is_file($neobitGatekeeper = __DIR__.'/../vendor/neobit/core/gatekeeper.php')) {
    require $neobitGatekeeper;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// 公開ディレクトリに実在するHTMLと古いPHPを、Laravelを起動せずに返す（Neobit\Core\Http\PublicFiles）。
// 古いPHPは、グローバルの場所で動かす
if (is_file($neobitPublicFiles = __DIR__.'/../vendor/neobit/core/src/Http/PublicFiles.php')) {
    require $neobitPublicFiles;
    $neobitPublicScript = PublicFiles::serve(__DIR__, dirname(__DIR__));
    if ($neobitPublicScript !== null) {
        require $neobitPublicScript;

        return;
    }
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
