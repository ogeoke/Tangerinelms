IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_assignment' AND xtype = 'U') DROP TABLE ebk_assignment;
IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_favourite' AND xtype = 'U') DROP TABLE ebk_favourite;
IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_progress' AND xtype = 'U') DROP TABLE ebk_progress;
IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_book' AND xtype = 'U') DROP TABLE ebk_book;
IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'ebk_category' AND xtype = 'U') DROP TABLE ebk_category;
