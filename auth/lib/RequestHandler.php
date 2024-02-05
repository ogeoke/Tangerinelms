<?php
declare(strict_types=1);

namespace Auth\Library;
use Auth\Service\HttpService;
use Auth\Controllers\RegisterController;
class RequestHandler
{
    private RegisterController $controller;
    private HttpService $httpService;
    private $formData;
    private $errors;
    protected $db;

    public function __construct(array $formData)
    {
        $this->httpService = new HttpService();
        $this->controller = new RegisterController();
        $this->formData = $formData;
        $this->db = \FormaLms\db\DbConn::getInstance();
    }

    /**
     * Validates form data.
     *
     * @return bool Returns true if the form data is valid, false otherwise.
     */
    private function validateFormData(): bool
    {
        $formData = $this->formData;

        $errors = [];
        $valid = true;

        // Validate Company Name
        if (empty($formData['companyname'])) {
            $errors[] = 'Company Name is required';
        }

        // Validate First Name
        if (empty($formData['firstname'])) {
            $errors[] = 'First Name is required';
        }

        // Validate Last Name
        if (empty($formData['lastname'])) {
            $errors[] = 'Last Name is required';
        }

        // Validate Username
        if (empty($formData['username'])) {
            $errors[] = 'Username is required';
        }

        // Validate Email
        if (empty($formData['email']) || !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Valid Email address is required';
        }

        // Validate Password
        if (empty($formData['password'])) {
            $errors[] = 'Password is required';
        }

        // Validate Confirm Password
        if (empty($formData['confirmpassword']) || $formData['password'] !== $formData['confirmpassword']) {
            $errors[] = 'Passwords do not match';
        }


        //check for comapny name existence
        $companyQry = "SELECT translation FROM core_org_chart WHERE translation = '".$formData['companyname']."' LIMIT 1";
        $companyRes = $this->db->query($companyQry);
        $companyExist = ($companyRes && ($this->db->num_rows($companyRes) > 0));

        if ($companyExist) {
            $errors[] = 'Company name already exist please enter a new one';
        }
        //check for username existence
        $usrQry = "SELECT userid FROM core_user WHERE userid = '/".$formData['username']."' LIMIT 1";
        $usrRes = $this->db->query($usrQry);
        $userExist = ($usrRes && ($this->db->num_rows($usrRes) > 0));

        if ($userExist) {
            $errors[] = 'Username already exist please enter a new one';
        }
        //check for email existence
        $emailQry = "SELECT email FROM core_user WHERE email = '".$formData['email']."' LIMIT 1";
        $emailRes = $this->db->query($emailQry);
        $emailExist = ($emailRes && ($this->db->num_rows($emailRes) > 0));

        if ($emailExist) {
            $errors[] = 'Email already exist please enter a new one';
        }

        $this->errors = $errors;

        if(count($errors)>0) $valid = false;

        return $valid;
    }

    /**
     * Creates an organization node using the provided form data.
     *
     * @param array $formData The form data containing the company name.
     * @return array The result of the createOrganization method call.
     */
    private function createOrganizationNode(array $formData)
    {
        $orgData = ['name_org' => $formData['companyname']];
        return $this->controller->createOrganization($orgData);
    }

    /**
     * Creates an admin profile using the provided form data and organization data.
     *
     * @param array $formData The form data containing the username, firstname, lastname, password, email, etc.
     * @param array $orgData The organization data containing the orgPath and orgCode.
     * @return array The result of the createAdminUser method of the RegisterController class.
     */
    private function createAdminProfile(array $formData, array $orgData)
    {
        $adminData = [
            'userid'    => $formData['username'],
            'firstname' => $formData['firstname'],
            'lastname'  => $formData['lastname'],
            'password'  => $formData['password'],
            'email'     => $formData['email'],
            'role'      => 'admin',
            'valid'     => 1,
            'orgchart'  => $orgData['orgPath'],
            'reg_code'  => $orgData['orgCode'],
            'reg_code_type'  => 'tree_man'
        ];

        return $this->controller->createAdminUser($adminData);
    }

    /**
     * This is a private method that assigns a user profile to a sub-admin.
     *
     * @param array $formData The form data containing the username and email of the user.
     * @param array $orgData The organization data containing the organization code.
     * @return bool Returns true if the user profile is successfully assigned, false otherwise.
     */
    private function assignUserProfile(array $formData, array $orgData)
    {
        $profileData = [
            'userid' => $formData['username'],
            'also_check_as_email' => $formData['email'],
            'profile_name' => 'sub-admin',
            'orgchart_code' => $orgData['orgCode']
        ];

        return $this->controller->assignAdminUserProfile($profileData);
    }

    /**
     * Creates and assigns a domain based on the provided form data and organization data.
     *
     * @param array $formData The form data containing the company name.
     * @param array $orgData The organization data containing the organization ID and domain name.
     * @return array The result of inserting the domain record.
     */
    private function createAndAssignDomain(array $formData, array $orgData)
    {
        $domainData = [
            'title' => $formData['companyname'],
            'domain' => $orgData['domain'],
            'parentId' => 0,
            'template' => 'standard',
            'orgId' => $orgData['orgID'],
            'mailConfigId' => 1
        ];

        return $this->controller->insertDomainRec($domainData);
    }

    /**
     * This is the run method of the RequestHandler class.
     * It handles the final output of the registration process.
     *
     * @return array The output array containing the registration status and data.
     */
    public function run(): array
    {
        //handles the final output
        $output = [
            'message' => 'Registration fail try again',
            'success' => false,
            'orgCreated' => false,
            'adminProfileCreated' => false,
            'profileAssigned' => false,
            'domainAssigned' => false,
        ];

        if (!$this->validateFormData()) {
            $output['errors'] = $this->errors;
            $output['message'] = "An error occurred: Registration fail";
            $output['success'] = false;
            return $output;
        }

        //initialize variables
        $userData =[];

        // Handle Organization Node creation
        $orgResp = $this->createOrganizationNode($this->formData);
        if ($orgResp === false) {
            $output['message'] = 'Organization creation failed';
            $output['success'] = false;
            return $output;
        }
        $orgData=$orgResp['data'];
        $userData = [
            'orgID' => $orgData['orgID'],
            'orgPath' => $orgData['orgPath'],
            'orgCode' => $orgData['orgCode'],
            'userrole' => 'admin'
        ];
        $output['orgCreated'] = true; // Organization was created successfully

        //create Admin profile for the organization
        $adminResp = $this->createAdminProfile($this->formData, $orgData);
        if ($adminResp === false) {
            $output['message'] = 'Admin profile creation failed';
            $output['success'] = false;
            $output['userData'] = $userData;
            return $output;
        }
        $output['adminProfileCreated'] = true; // Admin profile was created successfully
        $userData['userid'] = $adminResp['userid'];

        // Assign profile to user
        $profileResp = $this->assignUserProfile($this->formData, $orgData);
        if ($profileResp === false) {
            $output['success'] = false;
            $output['message'] = 'User assignment to admin profile failed';
            $output['userData'] = $userData;
            return $output;
        }
        $output['profileAssigned'] = true; //Profile was assigned successfully
        $output['userData'] = $userData;

        //create domain and assign template to organization
        $domain = $this->controller->nameToDomain($this->formData['companyname']);
        $orgData['domain'] = $domain;
        $domainResp = $this->createAndAssignDomain($this->formData, $orgData);
        if ($domainResp !== false) {
            $output['success'] = true;
            $output['message'] = 'Registration Completed successfully';
            $userData['domainname'] = $domain;
            $output['userData'] = $userData;
        } else {
            $output['success'] = false;
            $output['message'] = 'Domain assignment to admin company failed';
            $output['userData'] = $userData;
            return $output;
        }
        $output['domainAssigned'] = true; //Company Domain was assigned successfully

        $verificationData = [
            'userId' => $userData['userid'],
            'email' => $this->formData['email'],
            'fullName' => $this->formData['firstname'] . ', ' . $this->formData['lastname'],
            'domain' => $domain
        ];

        $verificationEmailResp = $this->controller->createEmailVerificationToken($verificationData);
        $output['verificationdata']= $verificationEmailResp;

        return $output;
    }

    /**
     * Prevents form resubmission.
     *
     * @param bool $enabled (optional) Whether to enable or disable form resubmission prevention. Default is true.
     * @return void
     */
    public function preventFormResubmission($enabled = true)
    {
        if ($enabled) {
            // Disable form resubmission
            echo
            "<script>
                if (window.history.replaceState) {
                    window.history.replaceState(null, null, window.location.href);
                }
            </script>";
        }
    }

}
