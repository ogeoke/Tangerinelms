UPDATE core_menu
SET sequence = CASE
    WHEN name = '_DASHBOARD' THEN 1
    WHEN name = '_MYCOURSES' THEN 2
    WHEN name = '_CATALOGUE' THEN 3
    WHEN name = '_PUBLIC_FORUM' THEN 4
    WHEN name = '_HELPDESK' THEN 5
END,
image = CASE
    WHEN name = '_MYCOURSES' THEN '<i class="icon-Layout-grid"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_CATALOGUE' THEN '<i class="icon-Library"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_PUBLIC_FORUM' THEN '<i class="icon-Group-chat"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_HELPDESK' THEN '<i class="icon-Question-circle"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_DASHBOARD' THEN '<i class="icon-Layout-4-blocks"><span class="path1"></span><span class="path2"></span></i>'
END
WHERE of_platform = 'lms';

UPDATE core_menu
SET image = CASE
    WHEN name = '_USER_MANAGMENT' THEN '<i class="icon-Group"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_FIRST_LINE_lms' THEN '<i class="icon-Library"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_CONTENTS' THEN '<i class="icon-Write"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_REPORT' THEN '<i class="icon-Chart-line"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_CONFIGURATION' THEN '<i class="icon-Settings-2"><span class="path1"></span><span class="path2"></span></i>'
    WHEN name = '_SUPPORT_DESK' THEN '<i class="icon-Question-circle"><span class="path1"></span><span class="path2"></span></i>'
END
WHERE of_platform IN ('framework','alms') and image !='';