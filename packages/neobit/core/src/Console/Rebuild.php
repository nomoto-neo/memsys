<?php

namespace Neobit\Core\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Neobit\Core\Operations\ViewRebuilder;

/**
 * 画面（Blade）の作り直しのコマンド。php artisan neobit:rebuildで動く。判断と作り直しは
 * Neobit\Core\Operations\ViewRebuilderにある。
 *
 * Laravelのスケジューラー（apacheのcron）には入れず、コードを更新する利用者（devapp）のcrontabから毎分動かす。
 * コンパイル済みの画面を、Webの利用者に書かせないため。
 * 元のファイルが変わっていなければ、何もせずに終わる。--forceを付けると、変わっていなくても作り直す。
 *
 * 手で流したときに何が行われたか分かるよう、結果をview:cacheと同じINFO・ERRORの形で出す。
 * cronでは表示を捨てる（> /dev/null）ので、表示が増えてもメールは届かない。
 */
#[Signature('neobit:rebuild {--force : 元のファイルが変わっていなくても、画面を作り直す}')]
#[Description('画面の元のファイルが変わっていれば、作り直す')]
class Rebuild extends Command
{
    use StatusLines;

    public function handle(): int
    {
        $rebuilder = new ViewRebuilder(base_path());

        // 前の回が動いている間は、何もせずに終わる。次の分に見直す
        if (! $rebuilder->lock()) {
            $this->infoLine('前の回が動いているので、何もせずに終わります。');

            return self::SUCCESS;
        }

        try {
            $done = $rebuilder->run(force: (bool) $this->option('force'));
        } finally {
            $rebuilder->unlock();
        }

        if ($done === []) {
            $this->infoLine('画面の元のファイルが変わっていないので、作り直していません。作り直すときは --force を付けてください。');

            return self::SUCCESS;
        }

        foreach ($done as $result) {
            if ($result['ok']) {
                $this->infoLine($result['message']);
            } else {
                $this->errorLine($result['message']);
            }
        }

        return self::SUCCESS;
    }
}
