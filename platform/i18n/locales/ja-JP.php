<?php
declare(strict_types=1);

/**
 * 日本語 UI 辞書 (ja-JP)。
 *
 * 覆盖顶部导航 / 底部导航 / 语言菜单等"外壳"文案；未收录的键回退到 en-US。
 */
return [
    'layout.language' => '言語',
    'layout.skip'     => 'メインコンテンツへスキップ',

    'aria.language' => '言語を切り替え',

    'nav.home'       => 'ホーム',
    'nav.search'     => '調達',
    'nav.global_search' => '検索',
    'nav.shops'      => 'マーケット',
    'nav.bom'        => 'BOM 構築',
    'nav.demands'    => '需要センター',
    'nav.projects'   => 'プロジェクト',
    'nav.supply'     => 'サプライチェーン',
    'nav.buyer'      => 'バイヤー',
    'nav.seller'     => 'セラー',
    'nav.enterprise' => '企業',
    'nav.merchant'   => 'マーチャント',
    'nav.service'    => 'サポート',
    'nav.messages'   => 'メッセージ',
    'nav.files'      => 'ファイル',
    'nav.developers' => '技術リソース',
    'nav.issues'     => '課題センター',
    'nav.task_center' => 'タスクセンター',

    'bottom.home'    => 'ホーム',
    'bottom.search'  => '調達',
    'bottom.bom'     => 'BOM',
    'bottom.demands' => '需要',
    'bottom.orders'  => '注文',
    'bottom.mine'    => 'マイページ',

    'header.login' => 'ログイン',

    // ---- 問題追跡 / コメント（動的） ----------------------------------
    'comment.like_aria'           => 'このコメントにいいね（現在 {n} 件）',
    'comment.issue_prefix'        => 'コメントから起票：',
    'comment.reply_placeholder'   => '{name} に返信…',
    'emoji.insert_aria'           => '{label}を挿入',
    'issue.trace.row'             => '{n} 行目',
    'issue.trace.row_required'    => '{n} 行目（必須）',
    'issue.trace.open_issue'      => '問題 {no} の詳細を開く（戻ると追跡表に戻ります）',
    'issue.trace.field_key'       => '重要項目 {n} 行目',
    'issue.trace.new_key'         => '新しい追跡項目：重要項目',
    'issue.w5h2_completeness'     => '5W2H 完成度 {p}%',
    'issue.w5h2_avg'              => '5W2H 平均完成度 {p}%',
    'issue.trace_rate'            => 'Trace 完了率 {p}%',
    'issue.select'                => '問題 {no} を選択',
    'issue.trace.row_trace_ref'   => '証拠または番号 {n} 行目',
];
