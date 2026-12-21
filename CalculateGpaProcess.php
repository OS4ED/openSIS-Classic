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
// Buffer output from legacy application includes.
ob_start();

error_reporting(0);

require_once('RedirectRootInc.php');

// Restrict GPA calculation to administrators.
if (
    empty($_SESSION['STAFF_ID']) ||
    ($_SESSION['PROFILE'] ?? '') !== 'admin'
) {
    http_response_code(403);
    exit('Access denied.');
}

// Only allow POST requests.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

// Verify the session-based CSRF token.
$csrfToken = $_POST['gpa_csrf_token'] ?? null;
$sessionToken = $_SESSION['gpa_csrf_token'] ?? null;

if (
    !is_string($csrfToken) ||
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $csrfToken)
) {
    http_response_code(403);
    exit('Invalid security token.');
}

// Validate the request parameter.
$mp = $_POST['mp'] ?? null;

if (!is_string($mp) || $mp === '' || $mp === '0') {
    http_response_code(400);
    exit('Invalid marking period.');
}

require_once('Warehouse.php');
require_once('Data.php');

// Verify the administrator's current database profile.
if (User('PROFILE') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

// Validate school, academic year and staff context.
$options = [
    'options' => [
        'min_range' => 1,
        'max_range' => 2147483647
    ]
];

$staffId = filter_var(
    $_SESSION['STAFF_ID'],
    FILTER_VALIDATE_INT,
    $options
);

$schoolId = filter_var(
    UserSchool(),
    FILTER_VALIDATE_INT,
    $options
);

$schoolYear = filter_var(
    UserSyear(),
    FILTER_VALIDATE_INT,
    $options
);

$mpId = filter_var(
    $mp,
    FILTER_VALIDATE_INT,
    $options
);

if ($mpId === false) {
    http_response_code(400);
    exit('Invalid marking period.');
}

if (
    $staffId === false ||
    $schoolId === false ||
    $schoolYear === false
) {
    http_response_code(403);
    exit('Invalid school context.');
}

// Verify school assignment and marking period ownership.
try {

    $permissionStmt = $connection->prepare(
        "SELECT 1
         FROM staff_school_relationship ssr
         INNER JOIN marking_periods mp
             ON mp.school_id = ssr.school_id
             AND mp.syear = ssr.syear
         WHERE ssr.staff_id = ?
           AND ssr.school_id = ?
           AND ssr.syear = ?
           AND mp.marking_period_id = ?
         LIMIT 1"
    );

    if (
        !$permissionStmt ||
        !$permissionStmt->bind_param(
            "iiii",
            $staffId,
            $schoolId,
            $schoolYear,
            $mpId
        ) ||
        !$permissionStmt->execute() ||
        !$permissionStmt->store_result()
    ) {
        throw new RuntimeException('Permission validation failed.');
    }

    $authorized = ($permissionStmt->num_rows === 1);
    $permissionStmt->close();

    if (!$authorized) {
        http_response_code(403);
        exit('Access denied.');
    }

} catch (Throwable $e) {

    error_log('GPA authorization check failed.');
    http_response_code(500);
    exit('Unable to verify permissions.');

}

// Check module-level permissions.
if (
    !AllowUse('grades/CalcGPA.php') ||
    !AllowEdit('grades/CalcGPA.php')
) {
    http_response_code(403);
    exit('Access denied.');
}

// Validate against available marking periods.
$availableMps = GetAllMP(
    GetMPTable(GetMP(UserMP(), 'TABLE')),
    UserMP()
);

$allowedMps = explode(
    ',',
    str_replace("'", '', (string) $availableMps)
);

if (!in_array($mp, $allowedMps, true)) {
    http_response_code(400);
    exit('Invalid marking period.');
}

try {

    $sql = "CREATE TEMPORARY TABLE temp_cum_gpa AS
        SELECT * FROM student_report_card_grades srcg
        WHERE credit_attempted = (
            SELECT MAX(credit_attempted)
            FROM student_report_card_grades srcg1
            WHERE srcg.course_period_id = srcg1.course_period_id
            AND srcg.student_id = srcg1.student_id
            AND srcg1.course_period_id IS NOT NULL
        )
        GROUP BY course_period_id, student_id, marking_period_id
        UNION
        SELECT * FROM student_report_card_grades
        WHERE course_period_id IS NULL
        AND report_card_grade_id IS NULL";

    if (!$connection->query($sql)) {
        throw new RuntimeException('Temporary table creation failed.');
    }

    if (!$connection->query("DROP TEMPORARY TABLE IF EXISTS tmp")) {
        throw new RuntimeException('Table cleanup failed.');
    }

    $stmt = $connection->prepare(
        "SELECT CALC_CUM_GPA_MP(?)"
    );

    if (!$stmt || !$stmt->bind_param("i", $mpId) || !$stmt->execute()) {
        throw new RuntimeException('GPA calculation failed.');
    }

    $stmt->store_result();
    $stmt->free_result();
    $stmt->close();

    if (!$connection->query("DROP TEMPORARY TABLE IF EXISTS tmp")) {
        throw new RuntimeException('Table cleanup failed.');
    }

    $stmt = $connection->prepare(
        "SELECT SET_CLASS_RANK_MP(?)"
    );

    if (!$stmt || !$stmt->bind_param("i", $mpId) || !$stmt->execute()) {
        throw new RuntimeException('Class rank calculation failed.');
    }

    $stmt->store_result();
    $stmt->free_result();
    $stmt->close();

    echo '<br/><table><tr><td width="38">
        <img src="assets/icon_ok.png" /></td>
        <td valign="middle"><span style="font-size:14px;">'
        . _theGradesFor . ' '
        . htmlspecialchars(GetMP($mp), ENT_QUOTES, 'UTF-8')
        . ' ' . _hasBeenCalculated
        . '.</span></td></tr></table>';

} catch (Throwable $e) {

    error_log('GPA calculation failed: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to calculate GPA.');

}

unset($_REQUEST['modfunc']);