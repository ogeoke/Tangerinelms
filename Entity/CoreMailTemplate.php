<?php

namespace Tangerine365\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * CoreMailTemplate
 *
 * @ORM\Table(name="core_mail_configs")
 * @ORM\Entity
 */
class CoreMailTemplate
{
    /**
     * @var int
     *
     * @ORM\Column(name="id", type="integer", nullable=false)
     * @ORM\Id
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /**
     * @var string|null
     *
     * @ORM\Column(name="title", type="string", length=255, nullable=true)
     */
    private $title;

    /**
     * @var string|null
     *
     * @ORM\Column(name="email_code", type="string", length=255, nullable=true)
     */
    private $emailCode;

    /**
     * @var string|null
     *
     * @ORM\Column(name="subject", type="string", length=255, nullable=true)
     */
    private $subject;

    /**
     * @var string|null
     *
     * @ORM\Column(name="body", type="text", length=65535, nullable=true)
     */
    private $body;

    /**
     * @var bool
     *
     * @ORM\Column(name="active", type="boolean", nullable=false, options={"default"=0})
     */
    private $active = '0';


}
