<?php

namespace Plugin\CourseCreator\Scorm\Package;

/**
 * The imsmanifest.xml of a package: one organization with one item per converted file, each item a SCO (a lesson that talks to
 * the LMS). SCORM 1.2 and SCORM 2004 (4th edition, without sequencing). Written with XMLWriter, so every title is escaped.
 */
final class Manifest
{
    /**
     * @param string $version  "1.2" or "2004"
     * @param array  $items    each: title, href (the start page), files (every file of the item, as package paths), module
     *                         (optional: consecutive items with the same module name are grouped under a heading of that name)
     * @param array  $shared   package paths of the files every item uses
     * @param string $seed     anything that makes the identifiers differ from other packages
     */
    public static function build(string $version, string $title, array $items, array $shared, string $seed): string
    {
        $is2004 = $version === '2004';
        $w = new \XMLWriter();
        $w->openMemory();
        $w->setIndent(true);
        $w->setIndentString('  ');
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('manifest');
        $w->writeAttribute('identifier', 'MANIFEST-' . substr(hash('sha256', $seed), 0, 12));
        $w->writeAttribute('version', $is2004 ? '1.3' : '1.0');
        if ($is2004) {
            $w->writeAttribute('xmlns', 'http://www.imsglobal.org/xsd/imscp_v1p1');
            $w->writeAttribute('xmlns:adlcp', 'http://www.adlnet.org/xsd/adlcp_v1p3');
            $w->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
            $w->writeAttribute('xsi:schemaLocation', 'http://www.imsglobal.org/xsd/imscp_v1p1 imscp_v1p1.xsd http://www.adlnet.org/xsd/adlcp_v1p3 adlcp_v1p3.xsd');
        } else {
            $w->writeAttribute('xmlns', 'http://www.imsproject.org/xsd/imscp_rootv1p1p2');
            $w->writeAttribute('xmlns:adlcp', 'http://www.adlnet.org/xsd/adlcp_rootv1p2');
            $w->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
            $w->writeAttribute('xsi:schemaLocation', 'http://www.imsproject.org/xsd/imscp_rootv1p1p2 imscp_rootv1p1p2.xsd http://www.adlnet.org/xsd/adlcp_rootv1p2 adlcp_rootv1p2.xsd');
        }

        $w->startElement('metadata');
        $w->writeElement('schema', 'ADL SCORM');
        $w->writeElement('schemaversion', $is2004 ? '2004 4th Edition' : '1.2');
        $w->endElement();

        $w->startElement('organizations');
        $w->writeAttribute('default', 'ORG-1');
        $w->startElement('organization');
        $w->writeAttribute('identifier', 'ORG-1');
        $w->writeElement('title', $title);
        $group = '';
        $modules = 0;
        foreach (array_values($items) as $i => $item) {
            $module = (string)($item['module'] ?? '');
            if ($module !== $group) {
                if ($group !== '') {
                    $w->endElement();
                }
                $group = $module;
                if ($group !== '') {
                    // a module: a heading with its lessons inside, not a lesson itself
                    $w->startElement('item');
                    $w->writeAttribute('identifier', 'MOD-' . (++$modules));
                    $w->writeAttribute('isvisible', 'true');
                    $w->writeElement('title', $group);
                }
            }
            $w->startElement('item');
            $w->writeAttribute('identifier', 'ITEM-' . ($i + 1));
            $w->writeAttribute('identifierref', 'RES-' . ($i + 1));
            $w->writeAttribute('isvisible', 'true');
            $w->writeElement('title', $item['title']);
            if (!$is2004 && !empty($item['requires'])) {
                // SCORM 1.2 prerequisites: the LMS keeps the lesson locked until the one named here is completed
                $w->startElement('adlcp:prerequisites');
                $w->writeAttribute('type', 'aicc_script');
                $w->text((string)$item['requires']);
                $w->endElement();
            }
            $w->endElement();
        }
        if ($group !== '') {
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();

        $w->startElement('resources');
        foreach (array_values($items) as $i => $item) {
            $w->startElement('resource');
            $w->writeAttribute('identifier', 'RES-' . ($i + 1));
            $w->writeAttribute('type', 'webcontent');
            $w->writeAttribute($is2004 ? 'adlcp:scormType' : 'adlcp:scormtype', 'sco');
            $w->writeAttribute('href', $item['href']);
            foreach (array_merge($item['files'], $shared) as $file) {
                $w->startElement('file');
                $w->writeAttribute('href', $file);
                $w->endElement();
            }
            $w->endElement();
        }
        $w->endElement();

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }
}
