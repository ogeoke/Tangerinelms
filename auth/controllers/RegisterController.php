<?php

declare(strict_types=1);

namespace Auth\Controllers;

use Auth\Service\HttpService;
use FormaLms\lib\Mailer\FormaMailer;
use Twig\Loader\FilesystemLoader;
use Twig\Environment;

class RegisterController
{
  protected $db;
  private HttpService $httpService;
  private string $baseUrl = "";

  public function __construct()
  {
    $this->httpService = new HttpService();
    $this->db = \FormaLms\db\DbConn::getInstance();
    $this->baseUrl = $this->getBaseUrl(true) . "api/user/";
  }


  /**
   * Create an organization
   *
   * @param Array $data = ['name_org' => '']
   * @return void
   */
  public function createOrganization(array $data)
  {
    // TODO
    $output = null;
    $orgcode = $this->getNextID();
    $orgID = null;
    try {
      $url = $this->baseUrl . "newOrg";
      $apidata = [
        'code' => $orgcode,
        'name_org' => $data['name_org'],
        'parent_org' => 0
      ];
      $res = HttpService::post($url, $apidata);
      if (!empty($res) && $res['success'] === true) {
        $orgID = $res['message'];
        $orgdet = $this->getOrgDet($orgID);
        $output = [
          'success' => true,
          'message' => 'Organization created successfully',
          'data' => $orgdet
        ];
      } else {
        $output = false;
      }
    } catch (\Exception $e) {
      $output = false;
    }
    return $output;
  }

  /**
   * Create an admin user
   *
   * @param array $data
   * @return void
   */
  public function createAdminUser(array $data)
  {
    // TODO
    $output = false;
    $userID = null;
    try {
      $url = $this->baseUrl . "createuser";
      $res = HttpService::post($url, $data);
      if (!empty($res)) {
        if (isset($res['success']) && $res['success'] === true) {
          $userID = $res['idst'];
          $output = [
            'success' => true,
            'message' => 'User created successfully',
            'userid' => $userID
          ];
        }
      }
    } catch (\Exception $e) {
      $output = false;
    }
    return $output;
  }

  /**
   * Assign newly created user to a company profile
   *
   * @param Array $data
   * @return void
   */
  public function assignAdminUserProfile(array $data)
  {
    $output = false;
    $userID = null;
    try {
      $url = $this->baseUrl . "assignProfile";
      $res = HttpService::post($url, $data);
      if (!empty($res)) {
        if (isset($res['success']) && $res['success'] === true) {
          $output = $this->assignAdminUsers($data);
        } else {
          $output = [
            'success' => false,
            'message' => $res['error']
          ];
        }
      }
    } catch (\Exception $e) {
      $output = false;
    }
    return $output;
  }

  /**
   * Assign newly created user to a admin profile
   *
   * @param array $data
   * @return void
   */
  public function assignAdminUsers(array $data)
  {
    $output = false;
    $userID = null;
    try {
      $url = $this->baseUrl . "admin_assignusers";
      $res = HttpService::post($url, $data);
      if (!empty($res)) {
        if (isset($res['success']) && $res['success'] === true) {
          $output = [
            'success' => true,
            'message' => 'Profile assigned successfully',
            'data' => $res
          ];
        } else {
          $output = [
            'success' => false,
            'message' => $res['error']
          ];
        }
      }
    } catch (\Exception $e) {
      $output = false;
    }
    return $output;
  }

  /**
   * Retrieves the next ID for a given table.
   *
   * @param string $tableName The name of the table.
   * @param string $prefix The prefix to be added to the ID.
   * @param int $length The length of the ID.
   * @return string The next ID.
   */
  public function getNextID(string $tableName = "core_org_chart_tree", string $prefix = "TAN", int $length = 6): string
  {
    try {

      $query = 'SELECT MAX(path) FROM %adm_org_chart_tree';
      $res = $this->db->query($query);
      if ($res && $this->db->num_rows($res) > 0) {
        [$path] = $this->db->fetch_row($res);
        $pathArray = explode('/', $path);
        $next_index = ((int)end($pathArray) + 1); //get next code index
      } else {
        $next_index = 1; //start with first code index
      }

      $length = ($length > 0) ? $length : 6;
      $nextID = str_pad((string)$next_index, $length, '0', STR_PAD_LEFT);

      return $prefix . $nextID;

    }
    catch (\Exception $e) {
      // return a default id if an error occurs
      return $prefix . str_pad("1", $length, '0', STR_PAD_LEFT);
    }
  }

  /**
   * Retrieves the next ID for a given table.
   *
   * @param string $tableName The name of the table.
   * @param string $prefix The prefix to be added to the ID.
   * @param int $length The length of the ID.
   * @return string The next ID.
   */
  public function getTableNextID(string $tableName, string $prefix = "TAN", int $length = 6): string
  {
    try {
      $query = "SELECT AUTO_INCREMENT
                    FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$tableName'";

      $res = $this->db->query($query);

      if ($res && $this->db->num_rows($res) > 0) {
        $row = $this->db->fetch_obj($res);
        $newID = (isset($row->AUTO_INCREMENT) && !empty($row->AUTO_INCREMENT)) ? $row->AUTO_INCREMENT : "1";
      } else {
        $newID = "1"; // Default ID if the query fails
      }

      $length = ($length > 0) ? $length : 6;
      $nextID = str_pad($newID, $length, '0', STR_PAD_LEFT);

      return $prefix . $nextID;
    } catch (\Exception $e) {
      // return a default id if an error occurs
      return $prefix . str_pad("1", $length, '0', STR_PAD_LEFT);
    }
  }

  private function getOrgDet($orgID)
  {
    $orgdet = [];
    $query = "select idOrg as orgID,path as orgPath,code as orgCode from core_org_chart_tree where idOrg = '" . $orgID . "' ";

    $rs = $this->db->query($query);
    if ($rs) {
      $orgdet = $this->db->fetch_assoc($rs);
    }

    return $orgdet;
  }

  public function nameToDomain($name, $suffix = '', $separator='')
  {
    return strtolower(str_replace(' ', $separator, $name)) . $suffix;
  }

  public function insertDomainRec(array $data)
  {
    $output = false;
    try {
      if (!empty($data) && is_array($data)) {
        $title = $data['title'];
        $domain = $data['domain'];
        $parentId = $data['parentId'];
        $template = $data['template'];
        $orgId = $data['orgId'];
        $mailConfigId = $data['mailConfigId'];

        $query = "INSERT INTO core_domain_configs(title, domain,parentId,template,orgId,mailConfigId) VALUES('$title','$domain', '$parentId','$template','$orgId','$mailConfigId') ";
        $res = $this->db->query($query);
        $id = $this->db->insert_id();

        if ($id) {
          $output = [
            'success' => true,
            'message' => 'Domain assigned successfully'
          ];

        }

        //update the template in the database
        $query = "UPDATE core_org_chart_tree SET associated_template='$template' WHERE idOrg='$orgId' ";
        $resp = $this->db->query($query);
      }
    }
    catch (\Exception $e) {
      $output = false;
    }
    return $output;
  }

  public function getBaseUrl(bool $includeprotocol = false)
  {
    // Check if the request is secure (HTTPS) or not
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';

    // Get the host (domain) of the server
    $host = $_SERVER['HTTP_HOST'];

    $uri = '/';
    if(in_array($host,['127.0.0.1','localhost']) || str_contains($host,"localhost")){
        $curUrl = trim($_SERVER['REQUEST_URI'],'\,/');
        $urlparts = explode('/', $curUrl);
        $uri .= $urlparts[0]."/";
    }
      // Get the current URL
      $protocol = ($includeprotocol) ? $protocol : '';
      $currentUrl =  $protocol. $host . $uri;

        return $currentUrl;
    }

    public function getSubDomainFromCurrentUrl(string $strSubdomain="", bool $includeprotocol = false): string{
      // Check if the request is secure (HTTPS) or not
      $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';

      // Get the current domain from the request
      $currentDomain = $_SERVER['HTTP_HOST'];
      $subdomain = '';
      // Extract the subdomain from the current domain
      $subDomainArray = explode('.', $currentDomain);
      if(count($subDomainArray) >=2){
        $subdomain = empty($strSubdomain) ? $subDomainArray[0] : $strSubdomain;
      }

      if($includeprotocol && !empty($subdomain)){
        $subdomain = $protocol.$subdomain;
      }
      return $subdomain;
    }

    /**
     * Generate a verification token.
     *
     * @param int $length The length of the token. Default is 6.
     * @return string The generated verification token.
     * @author Ebenezer
     * @date 29-01-2024
     *
     */
    public function generateVerificationToken($length = 6)
    {
        $characters = 'ABCDEFGHJKMNOPQRSTUVWXYZ123456789';
        $charactersLength = strlen($characters);

        if ($length > $charactersLength) {
            // If the length is greater than the number of available characters
            $length = $charactersLength;
        }

        // Shuffle the characters to ensure uniqueness
        $shuffledCharacters = str_shuffle($characters);

        // Take the first $length characters from the shuffled string
        $verificationToken = substr($shuffledCharacters, 0, $length);

        return $verificationToken;
    }


  /**
   * Inserts a verification token into the core_email_token table
   * and updates the email_verified field in the core_user table.
   *
   * @param int $userId The user ID.
   * @param string $email The user's email.
   * @return bool The result of the operation.
   */
  public function createEmailVerificationToken(array $userData)
  {
    $userId = $userData['userId'];
    $email = $userData['email'];

    // Generate verification token
    $verificationToken = $this->generateVerificationToken();

    // Insert into core_email_token table
    $insertTokenQuery = "INSERT INTO core_email_token (userid, email, token) VALUES ('$userId', '$email', '$verificationToken')";
    $tokenResult = $this->db->query($insertTokenQuery);

    if (!$tokenResult) {
      return false;
    }

    // Send a verification email to the user
    $this->sendVerificationEmail($userData, $verificationToken);

    // Update core_user table
    $updateQuery = "UPDATE core_user SET email_verified = 0 WHERE idst = '$userId'";
    $updateResult = $this->db->query($updateQuery);

    return $updateResult;
  }

private function sendVerificationEmail($userData, $verificationToken){
  $baseUrl =  $this->getBaseUrl(false);

  $userId = $userData['userId'];
  $email = $userData['email'];
  $fullName = $userData['fullName'];
  $domain = $userData['domain'];

  $subDomain = $this->getSubDomainFromCurrentUrl($domain,true);
  $fullUrl = $subDomain.'.'.$baseUrl;

  $token = $verificationToken;
  $encryptedToken = $this->encryptToken($email, $token);
  $verificationLink = "{$fullUrl}auth/verify-email.php?token=$encryptedToken";

  $useremail = [$userId => $email];
  $subject="Purple Academy - Verify your email";

  $loader = new FilesystemLoader('layout');
  $twig = new Environment($loader);
  $data=[
      'subject'=> $subject,
      'email' => $useremail,
      'name' => $fullName,
      'baseurl' => $fullUrl,
      'verification_link' =>$verificationLink
  ];
  $message = $twig->render('templates/verification-email.html.twig', ['data' => $data]);

  $mailer = FormaMailer::getInstance();
  $mailer->IsHTML(true);
  $res = $mailer->SendMail($useremail, $subject, $message);

  return $res;
}

public function encryptToken($email, $token)
{
    $data = json_encode(['email' => $email, 'token' => $token]);
    $encodedData = urlencode(base64_encode($data));
    return $encodedData;
}

// Receiver Side (verify-email.php)
public function decryptToken($encodedData)
{
    $decodedData = base64_decode(urldecode($encodedData));
    return json_decode($decodedData, true);
}

public function verifyToken($token){
  $verified = false;
  if(empty($token)){
    return false;
  }

  //decrypt the token into email and token
  $tokenArray = $this->decryptToken($token);
  if(empty($tokenArray) || !is_array($tokenArray)){
    return false;
  }
  $email = isset($tokenArray['email']) ? $tokenArray['email'] : "";
  $token = isset($tokenArray['token']) ? $tokenArray['token'] : "";
  //confirm that email and token is not empty
  if(empty($email) || empty($token)){
    return false;
  }

  $query = "SELECT * FROM core_email_token WHERE email='$email' AND token='$token' ORDER BY created_at DESC LIMIT 1";
  $res = $this->db->query($query);
    if ($res && $this->db->num_rows($res) > 0) {
      $row = $this->db->fetch_assoc($res);
      $userId=$row['userid'];
      $id = $row['id'];
      //UPDATE the core_user table and set the email_verified to true
      $updateQuery = "UPDATE core_user SET email_verified = 1 WHERE idst = '$userId'";
      $updateResult = $this->db->query($updateQuery);

      //delete the token from the database
      $deleteQuery = "DELETE FROM core_email_token WHERE id = '$id'";
      $deleteResult = $this->db->query($deleteQuery);

      return true;
    }
    else{
      return false;
    }

  return $verified;
}


}