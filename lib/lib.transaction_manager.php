<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Global transaction manager to ensure rollback on error
 * Provides a safe wrapper around database transactions with automatic rollback
 */
class TransactionManager
{
    private static $instance = null;
    private static $activeTransactions = [];
    private static $lastError = null;

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Begin a transaction
     * @param string $transactionId Unique identifier for this transaction
     * @param object $db Database connection object (optional)
     * @return bool
     */
    public static function beginTransaction($transactionId = null, $db = null)
    {
        if ($transactionId === null) {
            $transactionId = 'txn_' . uniqid();
        }

        if ($db === null) {
            $db = \Tangerine365\db\DbConn::getInstance();
        }

        try {
            $db->start_transaction();
            self::$activeTransactions[$transactionId] = [
                'db' => $db,
                'started_at' => time(),
                'callbacks' => []
            ];
            return true;
        } catch (\Exception $e) {
            self::$lastError = $e->getMessage();
            if (function_exists('logError')) {
                logError("Failed to begin transaction: " . $e->getMessage(), $e);
            }
            return false;
        }
    }

    /**
     * Add a callback to be executed during rollback
     * @param string $transactionId Transaction identifier
     * @param callable $callback Rollback callback
     */
    public static function addRollbackCallback($transactionId, callable $callback)
    {
        if (isset(self::$activeTransactions[$transactionId])) {
            self::$activeTransactions[$transactionId]['callbacks'][] = $callback;
        }
    }

    /**
     * Commit a transaction
     * @param string $transactionId Transaction identifier
     * @return bool
     */
    public static function commit($transactionId)
    {
        if (!isset(self::$activeTransactions[$transactionId])) {
            self::$lastError = "Transaction not found: $transactionId";
            return false;
        }

        $transaction = self::$activeTransactions[$transactionId];
        $db = $transaction['db'];

        try {
            $db->commit();
            // Clear rollback callbacks on successful commit
            self::$activeTransactions[$transactionId]['callbacks'] = [];
            unset(self::$activeTransactions[$transactionId]);
            return true;
        } catch (\Exception $e) {
            self::$lastError = $e->getMessage();
            if (function_exists('logError')) {
                logError("Failed to commit transaction: " . $e->getMessage(), $e);
            }
            // Attempt rollback on commit failure
            self::rollback($transactionId);
            return false;
        }
    }

    /**
     * Rollback a transaction and execute all callbacks
     * @param string $transactionId Transaction identifier
     * @return bool
     */
    public static function rollback($transactionId)
    {
        if (!isset(self::$activeTransactions[$transactionId])) {
            return false;
        }

        $transaction = self::$activeTransactions[$transactionId];
        $db = $transaction['db'];
        $callbacks = $transaction['callbacks'];

        $rollbackSuccess = true;

        // Execute rollback callbacks in reverse order (LIFO)
        foreach (array_reverse($callbacks) as $callback) {
            try {
                call_user_func($callback);
            } catch (\Exception $e) {
                $rollbackSuccess = false;
                if (function_exists('logError')) {
                    logError("Rollback callback failed: " . $e->getMessage(), $e);
                }
            }
        }

        // Perform database rollback
        try {
            $db->rollback();
        } catch (\Exception $e) {
            $rollbackSuccess = false;
            if (function_exists('logError')) {
                logError("Database rollback failed: " . $e->getMessage(), $e);
            }
        }

        unset(self::$activeTransactions[$transactionId]);
        return $rollbackSuccess;
    }

    /**
     * Execute a transaction with automatic rollback on error
     * @param string $transactionId Transaction identifier
     * @param callable $callback Function to execute within transaction
     * @param object $db Database connection (optional)
     * @return mixed Result from callback, or false on error
     */
    public static function execute($transactionId, callable $callback, $db = null)
    {
        if (!self::beginTransaction($transactionId, $db)) {
            return false;
        }

        try {
            $result = call_user_func($callback, $transactionId);
            self::commit($transactionId);
            return $result;
        } catch (\Exception $e) {
            self::rollback($transactionId);
            self::$lastError = $e->getMessage();
            if (function_exists('logError')) {
                logError("Transaction failed - rolling back: " . $e->getMessage(), $e);
            }
            throw $e;
        }
    }

    /**
     * Get all active transactions
     * @return array
     */
    public static function getActiveTransactions()
    {
        return self::$activeTransactions;
    }

    /**
     * Get the last error message
     * @return string|null
     */
    public static function getLastError()
    {
        return self::$lastError;
    }

    /**
     * Rollback all active transactions (emergency cleanup)
     */
    public static function rollbackAll()
    {
        $transactionIds = array_keys(self::$activeTransactions);
        foreach ($transactionIds as $txnId) {
            self::rollback($txnId);
        }
    }

    /**
     * Check if a transaction is active
     * @param string $transactionId
     * @return bool
     */
    public static function isActive($transactionId)
    {
        return isset(self::$activeTransactions[$transactionId]);
    }
}

/**
 * Global error and exception handler for rollback management
 */
class GlobalErrorHandler
{
    private static $initialized = false;

    public static function initialize()
    {
        if (self::$initialized) {
            return;
        }

        // Set error handler
        set_error_handler([self::class, 'handleError'], E_ALL);

        // Set exception handler
        set_exception_handler([self::class, 'handleException']);

        // Register shutdown function for fatal errors
        register_shutdown_function([self::class, 'handleShutdown']);

        self::$initialized = true;
    }

    /**
     * Handle errors
     */
    public static function handleError($errno, $errstr, $errfile, $errline)
    {
        // Check if error reporting is enabled for this error type
        if (!(error_reporting() & $errno)) {
            return false;
        }

        // Don't handle deprecation warnings in production
        if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
            return false;
        }

        // Log the error
        if (function_exists('logError')) {
            logError("PHP Error [$errno]: $errstr in $errfile:$errline");
        }

        // Rollback active transactions on fatal errors
        if (in_array($errno, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            TransactionManager::rollbackAll();
            return false;
        }

        return true;
    }

    /**
     * Handle exceptions
     */
    public static function handleException(\Throwable $e)
    {
        // Rollback active transactions on exception
        TransactionManager::rollbackAll();

        // Log the exception
        if (function_exists('logError')) {
            logError("Uncaught Exception: " . $e->getMessage(), $e);
        }

        // Re-throw to allow further handling
        throw $e;
    }

    /**
     * Handle shutdown (fatal errors)
     */
    public static function handleShutdown()
    {
        $error = error_get_last();
        if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            // Rollback active transactions on fatal error
            TransactionManager::rollbackAll();
            if (function_exists('logError')) {
                logError("Fatal Error: " . $error['message'] . " in " . $error['file'] . ":" . $error['line']);
            }
        }
    }
}

