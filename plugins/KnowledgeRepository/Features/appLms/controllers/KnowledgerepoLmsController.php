<?php

/* Tangerine365 - The E-Learning Suite */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/** Student-facing Knowledge Repository portal. */
class KnowledgerepoLmsController extends LmsController
{
    public $name = 'knowledgerepo';
    protected $_default_action = 'show';

    /** @var KnowledgerepoLms */
    public $model;

    /** @var \Plugin\KnowledgeRepository\KnowledgeService */
    protected $service;

    public function init()
    {
        \Plugin\KnowledgeRepository\Plugin::bootstrap();
        if (!\Plugin\KnowledgeRepository\Plugin::isAvailable()) {
            http_response_code(404);
            exit('Knowledge Repository is not available on this instance.');
        }
        $this->model = new KnowledgerepoLms();
        $this->service = \Plugin\KnowledgeRepository\KnowledgeService::getInstance();
        $cssFile = _plugins_ . '/KnowledgeRepository/assets/knowledgerepo.css';
        $cssVersion = is_file($cssFile) ? (int)filemtime($cssFile) : 1;
        Util::get_css(
            Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeRepository/assets/knowledgerepo.css?v=' . $cssVersion,
            true,
            true
        );
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/plugins/KnowledgeRepository/assets/knowledgerepo.pagination.js', true, true);
    }

    public function viewPath()
    {
        return _plugins_ . '/KnowledgeRepository/Features/appLms/views';
    }

    /** Portal landing page. Legacy query-string searches remain supported. */
    public function show()
    {
        if ($this->requestTerm() !== '' || (int)\Tangerine365\lib\Get::req('category', DOTY_INT, 0) > 0
            || trim((string)\Tangerine365\lib\Get::req('tag', DOTY_MIXED, '')) !== ''
            || trim((string)\Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, '')) !== '') {
            return $this->search();
        }

        $categories = $this->model->getCategoriesWithCounts();
        $topCategories = array_values(array_filter($categories, static function (array $category): bool {
            return empty($category['parent_id']);
        }));

        $this->render('show', [
            'categories' => $categories,
            'topCategories' => $topCategories,
            'featured' => $this->model->getFeatured(6),
            'recent' => $this->model->getRecent(6),
            'explore' => $this->model->search('', ['browse_all' => true, 'sort' => 'updated'], 0, 6)['rows'],
            'popularTags' => $this->service->getPopularTags(16),
            'types' => $this->typeLabels(),
            'itemUrl' => 'index.php?r=lms/knowledgerepo/view&id=',
        ]);
    }

    public function search()
    {
        $term = $this->requestTerm();
        $type = trim((string)\Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, ''));
        if (!isset($this->typeLabels()[$type])) {
            $type = '';
        }
        $categoryId = $this->positiveFilterId('category');
        $tagValue = trim((string)\Tangerine365\lib\Get::req('tag', DOTY_MIXED, ''));
        $tagId = ctype_digit($tagValue) && (int)$tagValue > 0 ? (int)$tagValue : 0;
        if ($tagId === 0 && $tagValue !== '') {
            $tag = $this->model->getTagBySlug($tagValue);
            $tagId = $tag ? (int)$tag['id'] : 0;
        }

        $filters = ['type' => $type, 'tag_id' => $tagId, 'browse_all' => true];
        if ($categoryId > 0) {
            $categoryIds = $this->model->getCategoryDescendantIds($categoryId);
            $filters['category_ids'] = $categoryIds ?: [-1];
        }

        $this->renderBrowse('Search Knowledge', 'Search', $term, $filters, [
            'categoryId' => $categoryId,
            'tagId' => $tagId,
        ]);
    }

    public function category()
    {
        $categoryId = max(0, (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        $category = $this->model->getCategory($categoryId);
        if ($category === null || $category['status'] !== 'active') {
            return $this->render('notfound');
        }

        $this->renderBrowse($category['name'], 'Category', $this->requestTerm(), [
            'category_ids' => $this->model->getCategoryDescendantIds($categoryId),
        ], [
            'category' => $category,
            'categoryId' => $categoryId,
            'subcategories' => $this->model->getCategoryChildren($categoryId),
            'categoryTrail' => $this->model->getCategoryBreadcrumbs($categoryId),
        ]);
    }

    /** Hierarchical, non-administrative category index. */
    public function categories()
    {
        $allowedPerPage = [10, 25, 50];
        $requestedPerPage = (int)\Tangerine365\lib\Get::req('per_page', DOTY_INT, 25);
        $perPage = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 25;
        $page = max(1, (int)\Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $term = $this->requestTerm();

        // Match the admin Categories page semantics: filter the depth-annotated
        // flat display list first, then paginate actual category rows.
        $categories = $this->model->getCategoriesWithCounts();
        if ($term !== '') {
            $categories = array_values(array_filter($categories, static function (array $category) use ($term): bool {
                $haystack = (string)$category['name'] . ' '
                    . (string)($category['description'] ?? '') . ' '
                    . (string)($category['slug'] ?? '');

                return stripos($haystack, $term) !== false;
            }));
        }

        $total = count($categories);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $startIndex = ($page - 1) * $perPage;
        $categories = array_slice($categories, $startIndex, $perPage);

        // As on the admin page, expose a toggle only if its child is available
        // in the current rendered page; this prevents empty expand controls at
        // filter and page boundaries.
        $visibleChildParents = [];
        foreach ($categories as $category) {
            if ($category['parent_id'] !== null) {
                $visibleChildParents[(int)$category['parent_id']] = true;
            }
        }
        foreach ($categories as &$category) {
            $category['has_children'] = isset($visibleChildParents[(int)$category['id']]);
        }
        unset($category);

        $query = ['per_page' => $perPage];
        if ($term !== '') {
            $query['q'] = $term;
        }
        $queryBase = 'index.php?r=lms/knowledgerepo/categories&' . http_build_query($query);

        $this->render('categories', [
            'categories' => $categories,
            'term' => $term,
            'total' => $total,
            'startIndex' => $startIndex,
            'perPage' => $perPage,
            'perPageOptions' => $allowedPerPage,
            'pagination' => $this->buildPagination($page, $perPage, $total, $queryBase),
        ]);
    }

    public function tag()
    {
        $tagId = max(0, (int)\Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        $tag = $tagId > 0 ? $this->model->getTag($tagId) : null;
        if ($tag === null) {
            return $this->render('notfound');
        }

        $type = trim((string)\Tangerine365\lib\Get::req('type', DOTY_ALPHANUM, ''));
        if (!isset($this->typeLabels()[$type])) {
            $type = '';
        }
        $categoryId = $this->positiveFilterId('category');
        $filters = ['tag_id' => $tagId, 'type' => $type];
        if ($categoryId > 0) {
            $categoryIds = $this->model->getCategoryDescendantIds($categoryId);
            $filters['category_ids'] = $categoryIds ?: [-1];
        }
        $this->renderBrowse('Knowledge tagged “' . $tag['name'] . '”', 'Tag: ' . $tag['name'], $this->requestTerm(), $filters, [
            'tag' => $tag,
            'tagId' => $tagId,
            'categoryId' => $categoryId,
        ]);
    }

    public function view()
    {
        return $this->renderItem();
    }

    /** Compatibility alias for existing LMS links. */
    public function item()
    {
        return $this->renderItem();
    }

    public function download()
    {
        $attachment = $this->model->getAttachment((int)\Tangerine365\lib\Get::gReq('id', DOTY_INT, 0));
        if ($attachment === null || $this->model->getVisibleItem((int)$attachment['knowledge_item_id']) === null) {
            Util::jump_to('index.php?r=lms/knowledgerepo/show');
        }

        $this->model->incrementDownloadCount((int)$attachment['id']);
        $this->model->recordDownload((int)$attachment['knowledge_item_id']);
        require_once _base_ . '/lib/lib.download.php';
        $manager = new \Plugin\KnowledgeRepository\KnowledgeAttachmentManager();
        if (strpos((string)$attachment['mime_type'], 'video/') === 0) {
            $manager->streamVideo($attachment);
        }
        $manager->streamDownload($attachment);
    }

    private function renderItem()
    {
        $item = $this->model->getVisibleItem(\Tangerine365\lib\Get::req('id', DOTY_MIXED, 0));
        if ($item === null) {
            return $this->render('notfound');
        }

        $attachmentsGrouped = $this->service->getAttachmentsGroupedByContent((int)$item['id']);
        $embeds = [];
        foreach ($item['contents'] as $block) {
            if ($block['content_type'] === 'video' && $block['source_type'] === 'external') {
                $embeds[$block['id']] = $this->service->videoEmbedUrl((string)$block['content']);
            }
        }

        if (empty($_SESSION['kr_viewed_items'][(int)$item['id']])) {
            $this->model->recordView((int)$item['id'], 'web');
            $_SESSION['kr_viewed_items'][(int)$item['id']] = true;
        }

        $this->render('item', [
            'item' => $item,
            'attachmentsByContent' => $attachmentsGrouped['content'],
            'itemAttachments' => $attachmentsGrouped['item'],
            'embeds' => array_filter($embeds),
            'downloadUrl' => 'index.php?r=lms/knowledgerepo/download&id=',
            'homeUrl' => 'index.php?r=lms/knowledgerepo/show',
            'categoryTrail' => $item['category_id'] ? $this->model->getCategoryBreadcrumbs((int)$item['category_id']) : [],
            'tagUrl' => 'index.php?r=lms/knowledgerepo/tag&id=',
            'isAdminPreview' => false,
            'typeLabels' => $this->typeLabels(false),
            'typeIcons' => $this->typeIcons(),
        ]);
    }

    private function renderBrowse(string $title, string $breadcrumbLabel, string $term, array $filters, array $extra = [])
    {
        $allowedPerPage = [10, 25, 50];
        $requestedPerPage = (int)\Tangerine365\lib\Get::req('per_page', DOTY_INT, 10);
        $perPage = in_array($requestedPerPage, $allowedPerPage, true) ? $requestedPerPage : 10;
        $page = max(1, (int)\Tangerine365\lib\Get::req('page', DOTY_INT, 1));
        $sort = trim((string)\Tangerine365\lib\Get::req('sort', DOTY_ALPHANUM, 'relevance'));
        if (!in_array($sort, ['relevance', 'updated', 'newest', 'title', 'popular'], true)) {
            $sort = 'relevance';
        }
        $filters['sort'] = $sort;
        $startIndex = ($page - 1) * $perPage;
        $results = $this->model->search($term, $filters, $startIndex, $perPage);
        if ($startIndex >= (int)$results['total'] && (int)$results['total'] > 0) {
            $page = 1;
            $startIndex = 0;
            $results = $this->model->search($term, $filters, 0, $perPage);
        }

        $route = 'lms/knowledgerepo/search';
        $query = ['sort' => $sort, 'per_page' => $perPage];
        if ($term !== '') {
            $query['q'] = $term;
        }
        if (!empty($extra['category'])) {
            $route = 'lms/knowledgerepo/category';
            $query['id'] = (int)$extra['category']['id'];
        } elseif (!empty($extra['tag'])) {
            $route = 'lms/knowledgerepo/tag';
            $query['id'] = (int)$extra['tag']['id'];
            if (!empty($filters['type'])) {
                $query['type'] = (string)$filters['type'];
            }
            if ((int)($extra['categoryId'] ?? 0) > 0) {
                $query['category'] = (int)$extra['categoryId'];
            }
        } else {
            if (!empty($filters['type'])) {
                $query['type'] = (string)$filters['type'];
            }
            if ((int)($extra['categoryId'] ?? 0) > 0) {
                $query['category'] = (int)$extra['categoryId'];
            }
            if ((int)($extra['tagId'] ?? 0) > 0) {
                $query['tag'] = (int)$extra['tagId'];
            }
        }
        $queryBase = 'index.php?r=' . $route . '&' . http_build_query($query);

        $this->render('browse', array_merge([
            'title' => $title,
            'breadcrumbLabel' => $breadcrumbLabel,
            'term' => $term,
            'results' => $results,
            'startIndex' => $startIndex,
            'perPage' => $perPage,
            'perPageOptions' => $allowedPerPage,
            'pagination' => $this->buildPagination($page, $perPage, (int)$results['total'], $queryBase),
            'categories' => $this->model->getCategoriesWithCounts(),
            'types' => $this->typeLabels(),
            'tags' => $this->service->getPopularTags(100),
            'selectedType' => (string)($filters['type'] ?? ''),
            'selectedSort' => $sort,
            'categoryId' => (int)($extra['categoryId'] ?? 0),
            'tagId' => (int)($extra['tagId'] ?? 0),
            'itemUrl' => 'index.php?r=lms/knowledgerepo/view&id=',
            'popularTags' => $this->service->getPopularTags(16),
            'isSearchPage' => empty($extra['category']) && empty($extra['tag']),
        ], $extra));
    }

    private function positiveFilterId(string $name): int
    {
        $value = trim((string)\Tangerine365\lib\Get::req($name, DOTY_MIXED, ''));
        if ($value === '' || $value === '0' || !ctype_digit($value)) {
            return 0;
        }

        return max(0, (int)$value);
    }

    private function requestTerm(): string
    {
        $term = trim((string)\Tangerine365\lib\Get::req('q', DOTY_STRING, ''));

        return $term !== '' ? $term : trim((string)\Tangerine365\lib\Get::req('search', DOTY_STRING, ''));
    }

    private function typeLabels(bool $plural = true): array
    {
        return $plural
            ? ['product' => 'Products', 'policy' => 'Policies', 'sop' => 'SOPs', 'faq' => 'FAQs', 'general' => 'General']
            : ['product' => 'Product', 'policy' => 'Policy', 'sop' => 'SOP', 'faq' => 'FAQ', 'general' => 'General'];
    }

    private function typeIcons(): array
    {
        return ['product' => 'boxes', 'policy' => 'file-text', 'sop' => 'clipboard-list', 'faq' => 'circle-help', 'general' => 'file'];
    }

    private function buildPagination(int $page, int $perPage, int $total, string $queryBase): array
    {
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $totalPages);
        $numbers = [1, $totalPages];
        for ($number = max(1, $page - 1); $number <= min($totalPages, $page + 1); ++$number) {
            $numbers[] = $number;
        }
        $numbers = array_values(array_unique($numbers));
        sort($numbers);
        $items = [];
        $previous = 0;
        foreach ($numbers as $number) {
            if ($previous && $number > $previous + 1) {
                $items[] = ['ellipsis' => true];
            }
            $items[] = ['page' => $number, 'url' => $queryBase . '&page=' . $number, 'active' => $number === $page];
            $previous = $number;
        }

        return [
            'previousUrl' => $page > 1 ? $queryBase . '&page=' . ($page - 1) : '',
            'nextUrl' => $page < $totalPages ? $queryBase . '&page=' . ($page + 1) : '',
            'items' => $items,
        ];
    }
}
