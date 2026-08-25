<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

/**
 * Student-facing controller of the Knowledge Repository.
 *
 * Route: index.php?r=lms/knowledgerepo/<task>
 */
class KnowledgerepoLmsController extends LmsController
{
    public $name = 'knowledgerepo';

    protected $_default_action = 'show';

    /** @var KnowledgerepoLms */
    public $model;

    /** @var \FormaLms\lib\Knowledge\KnowledgeService */
    protected $service;

    public function init()
    {
        $this->model = new KnowledgerepoLms();
        $this->service = \FormaLms\lib\Knowledge\KnowledgeService::getInstance();

        Util::get_css(FormaLms\lib\Get::rel_path('base') . '/addons/knowledgerepo/knowledgerepo.css');
    }

    /**
     * Home: search box, type/category filters, featured + recent lists.
     */
    public function show()
    {
        $term = trim((string)\FormaLms\lib\Get::req('search', DOTY_STRING, ''));
        $type = (string)\FormaLms\lib\Get::req('type', DOTY_ALPHANUM, '');
        $categoryId = (int)\FormaLms\lib\Get::req('category', DOTY_INT, 0);
        $tagSlug = trim((string)\FormaLms\lib\Get::req('tag', DOTY_ALPHANUM, ''));

        $tagId = 0;
        $tagName = '';
        if ($tagSlug !== '') {
            $tag = $this->service->getTagBySlug($tagSlug);
            if ($tag === null) {
                $tagId = -1; // unknown slug -> empty result set
            } else {
                $tagId = (int)$tag['id'];
                $tagName = $tag['name'];
            }
        }

        $results = null;
        if ($term !== '' || $tagId !== 0) {
            $results = $this->model->search($term, [
                'type' => $type,
                'category_id' => $categoryId,
                'tag_id' => $tagId,
            ], 0, 30);
        }

        $this->render('home', [
            'term' => $term,
            'type' => $type,
            'categoryId' => $categoryId,
            'tagSlug' => $tagSlug,
            'tagName' => $tagName,
            'results' => $results,
            'featured' => $this->model->getFeatured(6),
            'recent' => $this->model->getRecent(8),
            'popular' => $this->model->getPopular(6),
            'categories' => $this->model->getCategoriesWithCounts(),
            'types' => $this->typeLabels(),
            'typeCounts' => $this->model->getTypeCounts(),
            'popularTags' => $this->service->getPopularTags(20),
            'itemUrl' => 'index.php?r=lms/knowledgerepo/item&id=',
        ]);
    }

    // ------------------------------------------------------------------ internals

    private function typeLabels(): array
    {
        return [
            'product' => Lang::t('_KNR_PRODUCTS', 'knowledgerepo'),
            'policy' => Lang::t('_KNR_POLICIES', 'knowledgerepo'),
            'sop' => Lang::t('_KNR_SOPS', 'knowledgerepo'),
            'faq' => Lang::t('_KNR_FAQS', 'knowledgerepo'),
            'general' => Lang::t('_KNR_GENERAL', 'knowledgerepo'),
        ];
    }

    /**
     * Item detail page; accepts id or slug. Records the view.
     */
    public function item()
    {
        $idOrSlug = \FormaLms\lib\Get::req('id', DOTY_MIXED, 0);
        $item = $this->model->getVisibleItem($idOrSlug);

        if ($item === null) {
            return $this->render('notfound');
        }

        $attachmentsGrouped = $this->service->getAttachmentsGroupedByContent((int)$item['id']);

        $embeds = [];
        foreach ($item['contents'] as $block) {
            if ($block['content_type'] === 'video') {
                $embeds[$block['id']] = $this->service->videoEmbedUrl((string)$block['content']);
            }
        }

        $this->model->recordView((int)$item['id'], 'web');

        $this->render('item', [
            'item' => $item,
            'attachmentsByContent' => $attachmentsGrouped['content'],
            'itemAttachments' => $attachmentsGrouped['item'],
            'embeds' => array_filter($embeds),
            'downloadUrl' => 'index.php?r=lms/knowledgerepo/download&id=',
            'homeUrl' => 'index.php?r=lms/knowledgerepo/show',
        ]);
    }

    /**
     * Streams an attachment of a visible item.
     */
    public function download()
    {
        $attachment = $this->model->getAttachment((int)\FormaLms\lib\Get::gReq('id', DOTY_INT, 0));

        if ($attachment === null || $this->model->getVisibleItem((int)$attachment['knowledge_item_id']) === null) {
            Util::jump_to('index.php?r=lms/knowledgerepo/show');
        }

        $this->model->incrementDownloadCount((int)$attachment['id']);
        $this->model->recordDownload((int)$attachment['knowledge_item_id']);

        require_once _base_ . '/lib/lib.download.php';
        $manager = new \FormaLms\lib\Knowledge\KnowledgeAttachmentManager();
        $manager->streamDownload($attachment);
    }
}
