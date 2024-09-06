<?php

namespace FormaLms\db\queries\mysqli;

class MessageQuery
{
  public static function getCountUnreaded($params = [])
  {
    extract($params, EXTR_SKIP);
    return "
      SELECT `user`.idCourse, COUNT(*)
      FROM %adm_message_user AS `user`
      WHERE `user`.idUser = '" . $id_user . "' AND `user`.`read` = '" . _MESSAGE_UNREADED . "' AND (`user`.deleted = '" . _MESSAGE_VALID . "' OR `user`.deleted IS NULL)
      GROUP BY `user`.idCourse
    ";
  }
}
