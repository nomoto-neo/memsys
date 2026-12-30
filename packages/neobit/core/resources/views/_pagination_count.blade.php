{{--
    一覧の件数。例：4053件中 1〜20件
    ページ送り（neobit::_pagination）が取り込むほか、一覧の上などにも、これだけを置ける。文字だけを出し、囲む要素は置く側で書く。
    $paginatorは、paginate()で作った一覧。全部の件数を数えないsimplePaginate()の一覧には使えない。
--}}
@if ($paginator->total() === 0)
0件
@else
{{ $paginator->total() }}件中 {{ $paginator->firstItem() }}〜{{ $paginator->lastItem() }}件
@endif
