<?php

namespace Plugin\KnowledgeAssistant\Core\Support;

/**
 * The LMS refuses every POST request that does not carry the signature of the signed-in session (it signs the user out); a form built by
 * a plugin has to add it itself. Put field() just before the closing tag of each form.
 */
class Signature
{
    public static function field(): string
    {
        return '<input type="hidden" name="authentic_request" value="' . htmlspecialchars((string)\Util::getSignature(), ENT_QUOTES, 'UTF-8') . '" />';
    }
}
