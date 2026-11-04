IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'mgt_assignment' AND xtype = 'U') DROP TABLE mgt_assignment;
IF EXISTS (SELECT 1 FROM sysobjects WHERE name = 'mgt_manager' AND xtype = 'U') DROP TABLE mgt_manager;
