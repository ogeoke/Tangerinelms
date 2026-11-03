<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * This package define classes for XML DOM compatibility with PHP < 5
 * In Tangerine365 we use DOM API from PHP5 but you can use the platform also
 *	in PHP4. So in this package we redefine all the DOM API used in Tangerine365.
 * For do that we use domxml.
 *
 * @version 	$Id: lib.domxml5.php 113 2006-03-08 18:08:42Z ema $
 *
 * @author		Emanuele Sandri <emanuele (@) docebo (.) com>
 */
class Tangerine365DOMNode extends DOMNode
{
}
class Tangerine365DOMDocument extends DOMDocument
{
}
class Tangerine365DOMDocumentType extends DOMDocumentType
{
}
class Tangerine365DOMAttr extends DOMAttr
{
}
class Tangerine365DOMElement extends DOMElement
{
}
class Tangerine365DOMNodeList extends DOMNodeList
{
}
class Tangerine365DOMNamedNodeMap extends DOMNamedNodeMap
{
}
class Tangerine365DOMXPath extends DOMXPath
{
}
