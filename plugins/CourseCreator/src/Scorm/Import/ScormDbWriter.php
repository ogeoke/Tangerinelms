<?php

namespace Plugin\CourseCreator\Scorm\Import;

/**
 * The part of adding a package to a course that talks to the LMS: the same steps, with the same LMS classes and the same
 * tables, as the SCORM upload of the course's learning objects (appLms/modules/scorm/scorm.php, insitem), minus the web
 * request around it. It is the only part of the plugin that writes LMS tables, and the only part that cannot be tested without
 * an LMS: it is kept as small and as close to the original as possible.
 *
 * This class and the LMS code it mirrors must change together. If the LMS changes the way it imports a package, this must follow.
 */
class ScormDbWriter
{
    /** true when the site keeps its files on the server's own disk; false when it hands them to a file service (the LMS's fsmethod "fs") */
    public function localStorage(): bool
    {
        return function_exists('fsMethod') ? !fsMethod() : true;
    }

    /**
     * Hands a package to the site's file service, as the LMS's own SCORM upload does when the site keeps its files there (appLms/modules/scorm/scorm.php, the
     * fsMethod branch): api_sl_upload() with the SCORM flag, to a file of the SCORM folder named like the one the LMS would make. The service unpacks it and
     * answers with the address of the unpacked package, which is what the package row keeps in its path column and what the player opens the lessons from.
     *
     * @param string $remotePath the folder of the SCORM files and the name of the zip, from packageFolder()
     *
     * @return string the address of the unpacked package
     *
     * @throws \RuntimeException with a message fit to show the administrator
     */
    public function uploadPackage(string $zipPath, string $remotePath): string
    {
        require_once \FormaLms\lib\Forma::inc(_base_ . '/lib/lib.upload.php');
        $response = api_sl_upload($zipPath, $remotePath, '', true);
        $url = is_array($response) && !empty($response['success']) ? (string)($response['data']['file']['url'] ?? '') : '';
        $path = is_array($response) && !empty($response['success']) ? (string)($response['data']['file']['path'] ?? '') : '';
        if ($url === '' || $path === '' || strpos($url, 'http') !== 0) {
            logError('SCORM import: the file service did not take the package');

            throw new \RuntimeException('The file service did not accept the package.');
        }

        return rtrim($url, '/');
    }

    /** the folder of the files area that holds extracted SCORM packages, with a slash at both ends, as part of a path below _files_ */
    public function packageFolder(): string
    {
        $folder = trim(str_replace('\\', '/', (string)\FormaLms\lib\Get::sett('pathscorm', 'scorm/')), '/');

        return '/' . trim(_folder_lms_, '/') . '/' . ($folder !== '' ? $folder . '/' : '');
    }

    /**
     * Reads the manifest of the extracted package and writes the package, its resources, its organizations and its items.
     *
     * @param string $directory   full path of the extracted package (or, on a site that uses the file service, its address)
     * @param string $storedPath  what goes in the package row's path column: the folder name below the SCORM folder (or, with the file service, the address)
     *
     * @return int the id of the package (idscorm_package)
     *
     * @throws \RuntimeException with a message fit to show the administrator
     */
    public function importPackage(string $directory, string $storedPath, int $userId): int
    {
        $this->load();
        $cpm = new \CPManager();
        if (!$cpm->Open($directory) || !$cpm->ParseManifest()) {
            logError('SCORM import failed: ' . $cpm->errText . ' [' . $cpm->errCode . ']');

            throw new \RuntimeException('The LMS could not read the package (' . $this->safeError((int)$cpm->errCode) . ').');
        }
        $query = 'INSERT INTO %lms_scorm_package (idpackage,idProg,path,defaultOrg,idUser,scormVersion) VALUES'
            . " ('" . sanitizeData($cpm->identifier) . "','0','" . str_replace("'", "\\'", $storedPath) . "','" . sanitizeData($cpm->defaultOrg)
            . "','" . $userId . "','" . $cpm->scorm_version . "')";
        if (!sql_query($query)) {
            throw new \RuntimeException('The LMS could not save the package.');
        }
        $idscorm_package = (int)sql_insert_id();

        try {
            for ($i = 0; $i < $cpm->GetResourceNumber(); ++$i) {
                $info = $cpm->GetResourceInfo($cpm->GetResourceIdentifier($i));
                $query = 'INSERT INTO %lms_scorm_resources (idsco,idscorm_package,scormtype,href)'
                    . " VALUES ('" . sanitizeData($info['identifier']) . "','" . $idscorm_package . "','" . $info['scormtype'] . "','" . sanitizeData($info['href']) . "')";
                if (!sql_query($query) || sql_affected_rows() == 0) {
                    throw new \RuntimeException('The LMS could not save the lessons of the package.');
                }
            }
            $renderer = new \RendererDb($GLOBALS['dbConn'], $GLOBALS['prefix_lms'], $idscorm_package);
            $organizations = $cpm->orgElems;
            for ($i = 0; $i < $organizations->getLength(); ++$i) {
                $cpm->RenderOrganization($organizations->item($i)->getAttribute('identifier'), $renderer);
            }
            if ($cpm->defaultOrg == '-resource-') {
                $cpm->RenderOrganization('-resource-', $renderer);
            }
            $organization = new \Scorm_Organization($cpm->defaultOrg, $idscorm_package, $GLOBALS['dbConn']);
            if ($organization->err_code > 0) {
                logError('SCORM import failed: ' . $organization->getErrorText() . ' [' . $organization->getErrorCode() . ']');

                throw new \RuntimeException('The LMS could not read the outline of the package.');
            }
        } catch (\Throwable $e) {
            $this->rollback($idscorm_package, null);

            throw $e instanceof \RuntimeException ? $e : new \RuntimeException('The LMS could not save the package.');
        }

        return $idscorm_package;
    }

    /** Puts the package into the course as a learning object at the top level, at the end, like a SCORM object added by hand. */
    public function addToCourse(int $courseId, int $idscorm_package, string $title, int $userId): int
    {
        $this->load();
        // a SCORM learning object of the LMS points at the ORGANIZATION of the package (the LMS's own getMultipleResource turns a package into its organizations), not at
        // the package: the two numbers are the same only while both tables have been counting in step
        $row = sql_fetch_row(sql_query('SELECT o.idscorm_organization FROM %lms_scorm_organizations o JOIN %lms_scorm_package p ON p.idscorm_package = o.idscorm_package'
            . ' WHERE o.idscorm_package = ' . (int)$idscorm_package . ' ORDER BY (o.org_identifier = p.defaultOrg) DESC, o.idscorm_organization LIMIT 1'));
        $idscorm_organization = (int)($row[0] ?? 0);
        if ($idscorm_organization <= 0) {
            return 0;
        }
        $organisation = new \OrgDirDb($courseId);

        return (int)$organisation->addItem(0, $title, 'scormorg', $idscorm_organization, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
    }

    /** Undoes an import: the rows of the package, and the extracted files when a folder is given. Uses the LMS's own undo. */
    public function rollback(int $idscorm_package, ?string $directory): void
    {
        $this->load();
        scorm_rollback_import($idscorm_package, $directory);
    }

    private function safeError(int $code): string
    {
        switch ($code) {
            case SPSCORM_E_FILENOTFOND:
                return 'imsmanifest.xml was not found';
            case SPSCORM_E_INVALIDMANIFEST:
                return 'imsmanifest.xml is not valid';
        }

        return 'the package is not valid';
    }

    private function load(): void
    {
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/scorm.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/scorm/RendererDb.php');
        require_once \FormaLms\lib\Forma::inc(_lms_ . '/modules/organization/orglib.php');
    }
}
