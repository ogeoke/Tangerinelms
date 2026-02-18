<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

class AichatbotAlms extends Model
{
    public function __construct()
    {
        parent::__construct();
    }

    public function getPerm()
    {
        return [
            "view" => "standard/view.png",
            "add" => "",
            "mod" => "",
            "del" => "",
        ];
    }

    public function getDocuments(): array
    {
        $res = sql_query("
        SELECT id, title, type, status, created_at
            FROM ai_documents
            ORDER BY id DESC
        ");

        $list = [];

        while ($row = sql_fetch_assoc($res)) {
            $list[] = $row;
        }

        return $list;
    }

    public function getStats(): array
    {
        $stats = [];

        $stats['documents'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_documents")
        )[0];

        $stats['chunks'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_chunks")
        )[0];

        $stats['conversations'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_conversations")
        )[0];

        $stats['active_conversations'] = (int)sql_fetch_row(
            sql_query("SELECT COUNT(*) FROM ai_conversations WHERE status = 'active'")
        )[0];

        return $stats;
    }

    public function getRecentMessages(): array
    {
        $list = [];
        $aclManager = \FormaLms\lib\Forma::getAclManager();

        $res = sql_query("
        SELECT 
            m.sender,
            m.message,
            m.created_at,
            c.user_id
        FROM ai_messages m
        JOIN ai_conversations c 
            ON m.conversation_id = c.id
        ORDER BY m.id DESC
        LIMIT 20
        ");

        while ($row = sql_fetch_assoc($res)) {
            $userid = $row['user_id'];
            $user = $aclManager->getUser($userid,false,true);
            if($user){
                $username = $aclManager->relativeId($user['userid']);
                $row['username'] = $username;
            }
            $list[] = $row;
        }

        return $list;
    }
}
