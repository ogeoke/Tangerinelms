<?php
namespace Tangerine365\lib\FolderTree\Extension;

use Tangerine365\lib\FolderTree\FolderTreeNode;
use Tangerine365\lib\FolderTree\Extension\DefaultOrgDataNodeAction;


class OrgDataNode extends FolderTreeNode{ 

  public function __construct(string $id, string $name, bool $hasChildren, bool $isRoot = false) {

        $this->setId($id);
        $this->setName($name);
        $this->setHasChildren($hasChildren);
        if($isRoot) {
          $this->addAction(new RootOrgDataNodeAction());
        } else {
          $this->addAction(new DefaultOrgDataNodeAction());
        }
        

  }

}