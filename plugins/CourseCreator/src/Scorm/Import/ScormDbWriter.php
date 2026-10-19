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
    /** The LMS keeps extracted packages in a folder of the files area; a site that keeps files elsewhere (fsmethod other than "fs") is not supported. */
    public function localStorage(): bool
    {
        return function_exists('fsMethod') ? !fsMethod() : true;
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
     * @param string $directory   full path of the extracted package
     * @param string $storedPath  what goes in the package row's path column: the folder name below the SCORM folder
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
        $organisation = new \OrgDirDb($courseId);

        return (int)$organisation->addItem(0, $title, 'scormorg', $idscorm_package, '0', '0', $userId, '1.0', '_DIFFICULT_MEDIUM', '', '', '', '', date('Y-m-d H:i:s'));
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
