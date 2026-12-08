<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

// Moderators read and reply in premium discussions (the customer's spec);
// admins always can. Revoke it on the Permissions page to change that.
return Migration::addPermissions([
    'teaser.bypass' => Group::MODERATOR_ID,
]);
