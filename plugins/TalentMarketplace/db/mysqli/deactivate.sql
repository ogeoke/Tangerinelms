-- deactivating the plugin takes its report type out of the LMS Reports (saved reports stay)
UPDATE learning_report SET enabled = 0 WHERE class_name = 'TalentMarketplace';
