<?php

namespace Neobit\Core\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * コマンドの結果を、LaravelのINFO・WARN・ERRORと同じ見た目の行で出す。
 * Laravelの表示（$this->components->info()など）は、文の終わりが「.」「?」「!」「:」でないと「.」を足すので、
 * 日本語の文が「。.」で終わってしまうため。
 */
trait StatusLines
{
    /** 青いINFOを付けた行 */
    protected function infoLine(string $message): void
    {
        $this->statusLine('INFO', 'white', 'blue', $message);
    }

    /** 黄色いWARNを付けた行 */
    protected function warnLine(string $message): void
    {
        $this->statusLine('WARN', 'black', 'yellow', $message);
    }

    /** 赤いERRORを付けた行 */
    protected function errorLine(string $message): void
    {
        $this->statusLine('ERROR', 'white', 'red', $message);
    }

    /**
     * 見出しを付けた1行を出す。Laravelと同じく、前後に空行を1行ずつ置き、続けて出すときは前の空行を重ねない。
     * パスなどの「<」を色の指定と読み違えないよう、文はエスケープして出す
     */
    private function statusLine(string $title, string $foreground, string $background, string $message): void
    {
        $this->newLine(max(0, 2 - $this->output->newLinesWritten()));
        $this->line("  <fg={$foreground};bg={$background}> {$title} </> ".OutputFormatter::escape($message));
        $this->newLine();
    }
}
