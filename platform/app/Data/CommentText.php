<?php
declare(strict_types=1);

/** 评论文本安全渲染：转义 → 换行 → http(s) 超链接 → @提及。 */
final class CommentText
{
    public static function html(string $body): string
    {
        $html = nl2br(CuiHtml::e($body), false);
        $html = (string) preg_replace_callback(
            '~https?://[^\s<>"\']+~iu',
            static function (array $m): string {
                $raw = $m[0];
                $url = rtrim($raw, '.,!?;:，。！？；：、）)]}');
                $suffix = substr($raw, strlen($url));
                return '<a class="comment-link-inline" href="' . $url . '" target="_blank" rel="nofollow ugc noopener noreferrer">' . $url . '</a>' . $suffix;
            },
            $html
        );
        $html = (string) preg_replace(
            '/(?<![\p{L}\p{N}_@\/:.-])@([\p{L}\p{N}_-]{1,32})/u',
            '<span class="comment-mention">@$1</span>',
            $html
        );
        return $html;
    }
}
