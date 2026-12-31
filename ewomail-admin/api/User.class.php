<?php
// +----------------------------------------------------------------------
// | EwoMail
// +----------------------------------------------------------------------
// | Copyright (c) 2016 http://ewomail.com All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://ewomail.com/license.html)
// +----------------------------------------------------------------------
// | Author: Jun <gyxuehu@163.com>
// +----------------------------------------------------------------------
/**
 * 邮件用户操作类
 * Class User
 */
class User extends App
{
    /**
     * 获取一条数据
     * @param $id
     * @return mixed
     */
    public function getOne($id)
    {
        $id = intval($id);
        $data = App::$db->getOne("select * from ".table('users')." where id=".$id);
        if(!$data){
            E::error(1005);
        }
        return $data;
    }

    /**
     * 添加/修改数据
     * @param array $data
     * @param int $id
     */
    public function save($data=[],$id=0)
    {
        istatic($data);
        $email = strtolower(ipost('email'));
        $password = trim($_POST['password']);
        $password2 = trim($_POST['password2']);
        $is_password = intval(ipost('is_password'));
        $active = intval(ipost('active'));
        $limits = intval(ipost('limits'));
        $limitg = intval(ipost('limitg'));
        $uname = ipost('uname');
        $tel = ipost('tel');
        istatic([]);
        
        //修改资料时检查是否修改密码
        if(!$id || ($id && $is_password)){
            self::checkPassword($password,$password2);
        }
        
        if($id){
            $row = $this->getOne($id);
            if(!$row) E::error(1005);
            $email = $row['email'];
            $newData = [
                'active'=>$active,
                'limits'=>$limits,
                'limitg'=>$limitg,
                'uname'=>$uname,
                'tel'=>$tel
            ];
            
            if($is_password){
                $newData['password'] = md5($password);
            }
            App::$db->update("users",$newData,"id=$id");
        }else{
            
            if(!check_email($email)){
                E::error(L(1107).L(90103));
            }
            
            $arr = explode('@',$email);
            $name = $arr[0];
            $domain = $arr[1];
            
            if(strlen($name)<1){
                E::error(3074);
            }
            
            
            $domainRow = App::$db->getOne("select * from ".table("domains")." where name='$domain'");
            if(!$domainRow){
                E::error(3016);
            }
            
            if(App::$db->count("select count(id) from ".table("users")." where email='$email'")){
                E::error(3017);
            }
            
            $newData = [
                'email'=>$email,
                'active'=>$active,
                'domain_id'=>$domainRow['id'],
                'password'=>md5($password),
                'limits'=>$limits,
                'limitg'=>$limitg,
                'uname'=>$uname,
                'tel'=>$tel,
                'maildir'=>$this->createMailDir($name,$domain),
                'ctime'=>App::$format,
            ];
            App::$db->insert('users',$newData);
        }
        
        $logData = [
            'ac'=>$id?'edit':'add',
            'c'=>'邮件地址：'.$email
        ];
        AdminLog::save($logData);
    }
    
    /**
     * 创建邮件地址路径
     * */
    public function createMailDir($name,$domain)
    {
        $str1 = substr($name,0,1);
        $str2 = substr($name,1,1);
        $str3 = substr($name,2,1);
        if(!$str3){
            $str3 = $str2;
        }
        $date = new Date();
        $format = $date->format("%Y%m%d");
        $dir = C('maildir')."/vmail/$domain/$str1/$str2/$str3/$name.$format";
        return $dir;
    }

    /**
     * 批量添加邮箱账号
     * 每行一条，格式：账号@域名:密码 或 账号@域名,密码；省略密码则使用下方统一密码
     * @return array ['ok'=>成功数, 'fail'=>失败清单, 'success'=>成功清单]
     */
    public function batchAdd()
    {
        $accounts = ipost('accounts');
        $commonPwd = trim($_POST['password']);
        $commonPwd2 = trim($_POST['password2']);
        $active = intval(ipost('active'));
        if($active!==0 && $active!==1){
            $active = 1;
        }

        // 使用统一密码时校验两次一致、长度合规
        $useCommon = $commonPwd !== '';
        if($useCommon){
            if($commonPwd !== $commonPwd2){
                E::error(2021);
            }
            if(strlen($commonPwd)<8 || strlen($commonPwd)>20){
                E::error(2020);
            }
        }

        $lines = preg_split('/\r\n|\r|\n/', $accounts);
        $ok = 0;
        $success = [];
        $fail = [];

        foreach($lines as $line){
            $line = trim($line);
            if($line==='' || substr($line,0,1)==='#'){
                continue;
            }

            // 兼容冒号或逗号分隔账号与密码
            if(strpos($line, ':') !== false){
                $parts = explode(':', $line, 2);
            }elseif(strpos($line, ',') !== false){
                $parts = explode(',', $line, 2);
            }else{
                $parts = [$line, ''];
            }

            $email = strtolower(trim($parts[0]));
            $rowPwd = trim($parts[1]);
            $pwd = $rowPwd !== '' ? $rowPwd : $commonPwd;

            if(!check_email($email)){
                $fail[] = $email.'：邮箱格式错误';
                continue;
            }

            $arr = explode('@', $email);
            $name = $arr[0];
            $domain = $arr[1];
            if(strlen($name)<1){
                $fail[] = $email.'：账号名无效';
                continue;
            }

            $domainRow = App::$db->getOne("select * from ".table("domains")." where name='$domain'");
            if(!$domainRow){
                $fail[] = $email.'：域名不存在';
                continue;
            }

            if(App::$db->count("select count(id) from ".table("users")." where email='$email'")){
                $fail[] = $email.'：邮箱已存在';
                continue;
            }

            if(strlen($pwd)<8 || strlen($pwd)>20){
                $fail[] = $email.'：密码长度需8-20位';
                continue;
            }

            $newData = [
                'email'=>$email,
                'active'=>$active,
                'domain_id'=>$domainRow['id'],
                'password'=>md5($pwd),
                'limits'=>1,
                'limitg'=>1,
                'uname'=>'',
                'tel'=>'',
                'maildir'=>$this->createMailDir($name,$domain),
                'ctime'=>App::$format,
            ];
            App::$db->insert('users', $newData);
            $ok++;
            $success[] = $email;
        }

        return ['ok'=>$ok, 'fail'=>$fail, 'success'=>$success];
    }

    /**
     * 按前缀 + 起始序号/字母 + 个数批量生成邮箱
     * 序列类型 number：数字起始，两位补零（个数超 99 自动加长）；alpha：字母起始，bijective 26 进制进位 a-z, aa,ab...
     * @return array ['ok'=>成功数, 'fail'=>失败清单, 'success'=>成功清单]
     */
    public function batchGenerate()
    {
        $prefix  = strtolower(trim(ipost('prefix')));
        $domain  = strtolower(trim(ipost('domain')));
        $seqType = ipost('seq_type') === 'alpha' ? 'alpha' : 'number';
        $start   = trim(ipost('start'));
        $count   = intval(ipost('count'));
        $commonPwd  = trim($_POST['password']);
        $commonPwd2 = trim($_POST['password2']);
        $active  = intval(ipost('active'));
        if($active!==0 && $active!==1){
            $active = 1;
        }

        if(!preg_match('/^[a-z0-9_]{1,20}$/', $prefix)){
            E::error('邮箱前缀只能含字母、数字、下划线，长度 1-20 位');
        }
        if($count<1 || $count>500){
            E::error('生成个数需在 1-500 之间');
        }
        if($commonPwd===''){
            E::error('请填写统一密码');
        }
        if($commonPwd !== $commonPwd2){
            E::error(2021);
        }
        if(strlen($commonPwd)<8 || strlen($commonPwd)>20){
            E::error(2020);
        }

        $domainRow = App::$db->getOne("select * from ".table("domains")." where name='".addslashes($domain)."'");
        if(!$domainRow){
            E::error('域名不存在：'.$domain);
        }

        $startIdx = 0;
        if($seqType==='number'){
            if(!preg_match('/^\d+$/', $start)){
                E::error('数字起始需为非负整数');
            }
            $startIdx = intval($start);
        }else{
            if(!preg_match('/^[a-z]$/', strtolower($start))){
                E::error('字母起始需为 a-z 中的单个字母');
            }
            $startIdx = ord(strtolower($start)) - 97;
        }

        $ok = 0;
        $success = [];
        $fail = [];
        $maxSeq = $startIdx + $count - 1;
        $numLen = $seqType==='number' ? max(2, strlen((string)$maxSeq)) : 0;

        for($i=0; $i<$count; $i++){
            if($seqType==='number'){
                $seq = str_pad((string)($startIdx+$i), $numLen, '0', STR_PAD_LEFT);
            }else{
                $seq = $this->alphaSeq($startIdx+$i);
            }
            $name  = $prefix.$seq;
            $email = $name.'@'.$domain;

            if(!check_email($email)){
                $fail[] = $email.'：邮箱格式错误';
                continue;
            }
            if(App::$db->count("select count(id) from ".table("users")." where email='".addslashes($email)."'")){
                $fail[] = $email.'：邮箱已存在';
                continue;
            }

            $newData = [
                'email'=>$email,
                'active'=>$active,
                'domain_id'=>$domainRow['id'],
                'password'=>md5($commonPwd),
                'limits'=>1,
                'limitg'=>1,
                'uname'=>'',
                'tel'=>'',
                'maildir'=>$this->createMailDir($name,$domain),
                'ctime'=>App::$format,
            ];
            App::$db->insert('users', $newData);
            $ok++;
            $success[] = $email;
        }

        return ['ok'=>$ok, 'fail'=>$fail, 'success'=>$success];
    }

    /**
     * bijective base26 序号：0=>a, 25=>z, 26=>aa, 27=>ab
     * @param int $n
     * @return string
     */
    protected function alphaSeq($n)
    {
        $s = '';
        do{
            $r = $n % 26;
            $s = chr(97+$r).$s;
            $n = intval($n/26) - 1;
        }while($n>=0);
        return $s;
    }

    /**
     * 删除数据
     * @param $id
     */
    public function delete($id)
    {
        $id = intval($id);
        $row = $this->getOne($id);
        $where = "id=$id";
        App::$db->delete("users",$where);
        $logData = [
            'ac'=>'del',
            'c'=>'邮件地址：'.$row['email']
        ];
        AdminLog::save($logData);
    }

    /**
     * 检查密码
     * @param $password
     * @param $password2
     */
    public static function checkPassword($password,$password2)
    {
        if(strlen($password)<8 || strlen($password)>20){
            //密码字符数错误
            E::error(2020);
        }
        /*
        if(!preg_match("/[a-z]+[0-9]+/i",$password)){
            //密码必须包含字母和数字
            E::error(2040);
        }
        */
        if($password!=$password2){
            //2个密码不一致
            E::error(2021);
        }
    }
    
}
?>