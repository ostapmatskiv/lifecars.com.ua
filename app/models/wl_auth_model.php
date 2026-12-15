<?php

class wl_Auth_model {

    function authByCookies()
    {
        // SECURITY: auth_id - це md5 (32 hex). Інші значення (в т.ч. SQL-ін'єкції) відкидаємо.
        if(!is_string($_COOKIE['auth_id'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $_COOKIE['auth_id']))
            return false;

        if($user = $this->db->getAllDataById('wl_users', $_COOKIE['auth_id'], 'auth_id'))
        {
            $_SESSION['user']->id = $user->id;
            $_SESSION['user']->alias = $user->alias;
            $_SESSION['user']->name = $user->name;
            $_SESSION['user']->email = $user->email;
            $_SESSION['user']->phone = $user->phone;
            $_SESSION['user']->type = $user->type;
			$_SESSION['user']->status = $user->status;
            $_SESSION['user']->permissions = array('wl_users', 'wl_ntkd', 'wl_images', 'wl_video', 'wl_audio', 'wl_files');
            $_SESSION['user']->admin = $_SESSION['user']->manager = 0;

            if($user->type == 1)
                $_SESSION['user']->admin = 1;
            elseif($user->type == 2)
            {
                $search_forms = array();
                $_SESSION['user']->manager = 1;
                $this->db->select('wl_user_permissions as up', '*', $user->id, 'user');
                $this->db->join('wl_aliases', 'alias', '#up.permission');
                if($permissions = $this->db->get('array'))
                    foreach($permissions as $permission)
                    {
                        if($permission->permission == 0)
                            $_SESSION['user']->permissions[] = 'wl_comments';
                        if($permission->permission > 0)
                            $_SESSION['user']->permissions[] = $permission->alias;
                        else
                            $search_forms[] = -$permission->permission;
                    }
                if(!empty($search_forms))
                {
                    $_SESSION['user']->permissions[] = 'wl_forms';
                    if($forms = $this->db->getAllDataByFieldInArray('wl_forms', array('id' => $search_forms)))
                        foreach ($forms as $form) {
                            $_SESSION['user']->permissions[] = 'form_'.$form->name;
                        }
                }
            }

            $time5min = $user->last_login + 60*5;
            if(time() > $time5min)
                $this->db->updateRow('wl_users', array('last_login' => time()), $user->id);
        }
    }

}

?>
