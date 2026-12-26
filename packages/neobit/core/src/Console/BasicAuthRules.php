<?php

namespace Neobit\Core\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Neobit\Core\Security\BasicAuth;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * ベーシック認証の、Apacheの設定に組み込む決まりを書き出すコマンド。php artisan neobit:basic-auth で動く。
 *
 * 範囲と、認証なしで開けるURLは、設定（neobit.securityのbasic_auth_areas・basic_auth_open_paths）から読む。
 * ファイルのパスは、実行したサーバーのものになる。画面に出すだけで、Apacheの設定には書かない。
 * 組み込むのは、サーバーを管理する人が、configtestで確かめながら行うため。
 */
#[Signature('neobit:basic-auth')]
#[Description('ベーシック認証の、Apacheの設定に組み込む決まりを書き出す')]
class BasicAuthRules extends Command
{
    public function handle(): int
    {
        // <If …>などを、文字の色のタグとして読ませずに、そのまま出す
        $this->output->write(BasicAuth::serverRules(), false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
