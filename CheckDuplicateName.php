<?php
#**************************************************************************
#  openSIS is a free student information system for public and non-public 
#  schools from Open Solutions for Education, Inc. web: www.os4ed.com
#
#  openSIS is  web-based, open source, and comes packed with features that 
#  include student demographic info, scheduling, grade book, attendance, 
#  report cards, eligibility, transcripts, parent portal, 
#  student portal and more.   
#
#  Visit the openSIS web site at http://www.opensis.com to learn more.
#  If you have question regarding this system or the license, please send 
#  an email to info@os4ed.com.
#
#  This program is released under the terms of the GNU General Public License as  
#  published by the Free Software Foundation, version 2 of the License. 
#  See license.txt.
#
#  This program is distributed in the hope that it will be useful,
#  but WITHOUT ANY WARRANTY; without even the implied warranty of
#  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
#  GNU General Public License for more details.
#
#  You should have received a copy of the GNU General Public License
#  along with this program.  If not, see <http://www.gnu.org/licenses/>.
#
#***************************************************************************************


// Buffer output from legacy includes.
ob_start();

error_reporting(0);

require_once 'RedirectRootInc.php';

function duplicateNameResponse($status, $message)
{
    if (ob_get_level() > 0) {
        ob_clean();
    }

    http_response_code($status);

    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    exit($message);
}

// Restrict access to administrator accounts.
if (
    empty($_SESSION['STAFF_ID']) ||
    ($_SESSION['PROFILE'] ?? '') !== 'admin'
) {
    duplicateNameResponse(403, 'Access denied.');
}

// Only allow the existing read-only GET operation.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    duplicateNameResponse(405, 'Method not allowed.');
}

// Only the school title duplicate check is supported.
if (
    ($_GET['table_name'] ?? null) !== 'schools' ||
    ($_GET['field_name'] ?? null) !== 'title'
) {
    duplicateNameResponse(400, 'Invalid duplicate check.');
}

$val = $_GET['val'] ?? null;
$fieldId = $_GET['field_id'] ?? null;
$rawId = $_GET['id'] ?? '0';

if (
    !is_string($val) ||
    strlen($val) > 4096 ||
    !is_string($fieldId) ||
    !preg_match('/\A[A-Za-z0-9_.:\[\]-]{1,128}\z/', $fieldId) ||
    !is_string($rawId)
) {
    duplicateNameResponse(400, 'Invalid request.');
}

$id = filter_var(
    $rawId,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 0,
            'max_range' => 2147483647
        ]
    ]
);

if ($id === false) {
    duplicateNameResponse(400, 'Invalid school ID.');
}

require_once 'Warehouse.php';
require_once 'Data.php';

// Verify the current administrator profile.
if (User('PROFILE') !== 'admin') {
    duplicateNameResponse(403, 'Access denied.');
}

// Verify module-level permissions.
$canManageSchool =
    AllowUse('schoolsetup/Schools.php') &&
    AllowEdit('schoolsetup/Schools.php');

$canCopySchool =
    AllowUse('schoolsetup/CopySchool.php') &&
    AllowEdit('schoolsetup/CopySchool.php');

if (!$canManageSchool && !$canCopySchool) {
    duplicateNameResponse(403, 'Access denied.');
}

// Only exclude the current school during an edit.
if (
    $id > 0 &&
    (!$canManageSchool || $id !== (int) UserSchool())
) {
    duplicateNameResponse(403, 'Access denied.');
}

$val = trim($val);

if ($val === '') {
    duplicateNameResponse(200, '0_' . $fieldId . '_school name');
}

try {

    // Fixed SQL identifiers with bound parameters.
    $stmt = $connection->prepare(
        "SELECT 1 FROM schools
         WHERE UPPER(TITLE) = UPPER(?)
         AND ID <> ?
         LIMIT 1"
    );

    if (
        !$stmt ||
        !$stmt->bind_param("si", $val, $id) ||
        !$stmt->execute() ||
        !$stmt->store_result()
    ) {
        throw new RuntimeException('Duplicate check failed.');
    }

    $exists = ($stmt->num_rows > 0) ? 1 : 0;

    $stmt->close();

    // Preserve the existing AJAX response format.
    duplicateNameResponse(
        200,
        $exists . '_' . $fieldId . '_school name'
    );

} catch (Throwable $e) {

    error_log('School duplicate name check failed.');

    duplicateNameResponse(
        500,
        'Unable to check school name.'
    );
}

?>