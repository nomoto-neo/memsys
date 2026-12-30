{{--
    一覧のページ送り。左に件数（neobit::_pagination_count）、右にページ番号を並べる。スマホでは「前へ」「次へ」だけにする。
    @includeではなく、一覧の変数から$records->links('neobit::_pagination')で呼ぶ。
    $paginator（一覧）と$elements（並べるページ番号）は、links()が渡す。1ページに収まる一覧では何も出さない。
--}}
@if ($paginator->hasPages())
    <nav class="d-flex justify-content-between" aria-label="ページ送り">
        {{-- スマホ：前へ・次へ --}}
        <div class="d-flex justify-content-between flex-fill d-sm-none">
            <ul class="pagination">
                @if ($paginator->onFirstPage())
                    <li class="page-item disabled" aria-disabled="true"><span class="page-link">前へ</span></li>
                @else
                    <li class="page-item"><a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">前へ</a></li>
                @endif

                @if ($paginator->hasMorePages())
                    <li class="page-item"><a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next">次へ</a></li>
                @else
                    <li class="page-item disabled" aria-disabled="true"><span class="page-link">次へ</span></li>
                @endif
            </ul>
        </div>

        {{-- 広い画面：件数とページ番号 --}}
        <div class="d-none flex-sm-fill d-sm-flex align-items-sm-center justify-content-sm-between">
            <div class="small text-muted">
                @include('neobit::_pagination_count')
            </div>

            <ul class="pagination">
                {{-- 前のページ --}}
                @if ($paginator->onFirstPage())
                    <li class="page-item disabled" aria-disabled="true" aria-label="前へ">
                        <span class="page-link" aria-hidden="true">&lsaquo;</span>
                    </li>
                @else
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="前へ">&lsaquo;</a>
                    </li>
                @endif

                {{-- ページ番号。文字の要素は、間のページを省いた「...」 --}}
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="page-item disabled" aria-disabled="true"><span class="page-link">{{ $element }}</span></li>
                    @else
                        @foreach ($element as $page => $url)
                            @if ($page === $paginator->currentPage())
                                <li class="page-item active" aria-current="page"><span class="page-link">{{ $page }}</span></li>
                            @else
                                <li class="page-item"><a class="page-link" href="{{ $url }}">{{ $page }}</a></li>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                {{-- 次のページ --}}
                @if ($paginator->hasMorePages())
                    <li class="page-item">
                        <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="次へ">&rsaquo;</a>
                    </li>
                @else
                    <li class="page-item disabled" aria-disabled="true" aria-label="次へ">
                        <span class="page-link" aria-hidden="true">&rsaquo;</span>
                    </li>
                @endif
            </ul>
        </div>
    </nav>
@endif
