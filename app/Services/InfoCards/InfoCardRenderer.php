<?php

namespace App\Services\InfoCards;

use App\Models\InfoCard;
use App\Models\InfoCardVariant;
use App\Models\InfoCardVersion;
use App\Support\SafeHtml;
use Webkul\Core\Traits\PDFHandler;

/**
 * HTML and PDF of an info card: the content combined with the current version of the chosen layout template (only the
 * content has versions). Content is always cleaned of active content first; unreadable content is refused.
 */
class InfoCardRenderer
{
    use PDFHandler;

    public function versionHtml(InfoCardVersion $version): string
    {
        if ($version->contentIsUnreadable()) {
            throw new InfoCardUnreadableException;
        }

        $variant = $version->variant;

        return $this->render($variant->infoCard, $variant->language, (string) $version->content, [
            'version'      => $version->version,
            'published_at' => $version->published_at,
            'is_draft'     => false,
        ]);
    }

    public function draftHtml(InfoCardVariant $variant): string
    {
        if ($variant->draftIsUnreadable()) {
            throw new InfoCardUnreadableException;
        }

        return $this->render($variant->infoCard, $variant->language, (string) $variant->draft_content, [
            'version'      => null,
            'published_at' => null,
            'is_draft'     => true,
        ]);
    }

    public function pdf(string $html): string
    {
        return $this->pdfBinaryFromHtml($html);
    }

    /**
     * @param  array{version: ?int, published_at: mixed, is_draft: bool}  $meta
     */
    private function render(InfoCard $card, string $language, string $content, array $meta): string
    {
        return view($card->template->view(), [
            'card'     => $card,
            'template' => $card->template,
            'language' => $language,
            'content'  => SafeHtml::clean($content),
            'meta'     => $meta,
        ])->render();
    }
}
