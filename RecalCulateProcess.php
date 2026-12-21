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
$csrfToken = $_POST['gpa_recalc_csrf_token'] ?? null;
$sessionToken = $_SESSION['gpa_recalc_csrf_token'] ?? null;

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
    !AllowUse('grades/FixGPA.php') ||
    !AllowEdit('grades/FixGPA.php')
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


// Validate the selected student IDs.
$studentsInput = $_POST['students'] ?? null;

if (!is_string($studentsInput) || $studentsInput === '') {
    http_response_code(400);
    exit('Invalid student selection.');
}

$studentIds = [];

foreach (explode(',', $studentsInput) as $studentId) {

    $validatedId = filter_var(
        $studentId,
        FILTER_VALIDATE_INT,
        $options
    );

    if ($validatedId === false) {
        http_response_code(400);
        exit('Invalid student ID.');
    }

    $studentIds[] = $validatedId;
}

$studentIds = array_values(array_unique($studentIds));

// Verify all selected students belong to the authorized school and year.
try {

    $placeholders = implode(
        ',',
        array_fill(0, count($studentIds), '?')
    );

    $sql = "SELECT COUNT(DISTINCT student_id)
            FROM student_enrollment
            WHERE school_id = ?
              AND syear = ?
              AND student_id IN ($placeholders)";

    $studentStmt = $connection->prepare($sql);

    $params = array_merge(
        [$schoolId, $schoolYear],
        $studentIds
    );

    $types = str_repeat('i', count($params));

    if (
        !$studentStmt ||
        !$studentStmt->bind_param($types, ...$params) ||
        !$studentStmt->execute() ||
        !$studentStmt->bind_result($authorizedCount) ||
        $studentStmt->fetch() !== true
    ) {
        throw new RuntimeException('Student authorization failed.');
    }

    $studentStmt->close();

    if ((int) $authorizedCount !== count($studentIds)) {
        http_response_code(403);
        exit('Unauthorized student selection.');
    }

} catch (Throwable $e) {

    error_log('GPA recalculation student authorization failed.');

    http_response_code(500);
    exit('Unable to verify student permissions.');
}

// Safely copy, delete and restore selected grade records.
$transactionStarted = false;

try {

    $columns = "syear, school_id, student_id, course_period_id,
        report_card_grade_id, report_card_comment_id, comment,
        grade_percent, marking_period_id, grade_letter,
        weighted_gp, unweighted_gp, gp_scale, gpa_cal,
        credit_attempted, credit_earned, credit_category,
        course_code, course_title, id";

    $placeholders = implode(
        ',',
        array_fill(0, count($studentIds), '?')
    );

    $where = "school_id = ?
              AND syear = ?
              AND marking_period_id = ?
              AND course_period_id IS NOT NULL
              AND student_id IN ($placeholders)";

    $params = array_merge(
        [$schoolId, $schoolYear, (string) $mpId],
        $studentIds
    );

    $types = 'iis' . str_repeat('i', count($studentIds));

    if (!$connection->query(
        "DROP TEMPORARY TABLE IF EXISTS TEMP_SRCG"
    )) {
        throw new RuntimeException('Temporary table cleanup failed.');
    }

    if (!$connection->query(
        "CREATE TEMPORARY TABLE TEMP_SRCG AS
         SELECT $columns
         FROM student_report_card_grades
         WHERE 1 = 0"
    )) {
        throw new RuntimeException('Temporary table creation failed.');
    }

    if (!$connection->begin_transaction()) {
        throw new RuntimeException('Unable to start transaction.');
    }

    $transactionStarted = true;

    // Lock the selected records before copying them.
    $stmt = $connection->prepare(
        "SELECT id
         FROM student_report_card_grades
         WHERE $where
         FOR UPDATE"
    );

    if (
        !$stmt ||
        !$stmt->bind_param($types, ...$params) ||
        !$stmt->execute() ||
        !$stmt->store_result()
    ) {
        throw new RuntimeException('Unable to lock grade records.');
    }

    $expectedRows = $stmt->num_rows;
    $stmt->close();

    // Copy the selected grade records.
    $stmt = $connection->prepare(
        "INSERT INTO TEMP_SRCG ($columns)
         SELECT $columns
         FROM student_report_card_grades
         WHERE $where"
    );

    if (
        !$stmt ||
        !$stmt->bind_param($types, ...$params) ||
        !$stmt->execute()
    ) {
        throw new RuntimeException('Unable to copy grade records.');
    }

    $copiedRows = $stmt->affected_rows;
    $stmt->close();

    if ($copiedRows !== $expectedRows) {
        throw new RuntimeException('Copied record count mismatch.');
    }

    // Delete only the authorized grade records.
    $stmt = $connection->prepare(
        "DELETE FROM student_report_card_grades
         WHERE $where"
    );

    if (
        !$stmt ||
        !$stmt->bind_param($types, ...$params) ||
        !$stmt->execute()
    ) {
        throw new RuntimeException('Unable to delete grade records.');
    }

    $deletedRows = $stmt->affected_rows;
    $stmt->close();

    if ($deletedRows !== $copiedRows) {
        throw new RuntimeException('Deleted record count mismatch.');
    }

    // Restore the same records.
    if (!$connection->query(
        "INSERT INTO student_report_card_grades ($columns)
         SELECT $columns FROM TEMP_SRCG"
    )) {
        throw new RuntimeException('Unable to restore grade records.');
    }

    if ($connection->affected_rows !== $deletedRows) {
        throw new RuntimeException('Restored record count mismatch.');
    }

    if (!$connection->query(
        "DROP TEMPORARY TABLE TEMP_SRCG"
    )) {
        throw new RuntimeException('Temporary table cleanup failed.');
    }

    if (!$connection->commit()) {
        throw new RuntimeException('Unable to commit grade changes.');
    }

    $transactionStarted = false;

} catch (Throwable $e) {

    if ($transactionStarted) {
        $connection->rollback();
    }

    try {
        $connection->query(
            "DROP TEMPORARY TABLE IF EXISTS TEMP_SRCG"
        );
    } catch (Throwable $cleanupError) {
        error_log('GPA temporary table cleanup failed.');
    }

    error_log('GPA grade restoration failed: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to process grade records.');
}

$students_RET = DBGet(DBQuery('SELECT STUDENT_ID,MARKING_PERIOD_ID FROM student_report_card_grades WHERE SYEAR=\'' . UserSyear() . '\' AND SCHOOL_ID=\'' . UserSchool() . '\' AND COURSE_PERIOD_ID IS NULL GROUP BY MARKING_PERIOD_ID'));
foreach ($students_RET as $stu_key => $stu_val) {
  $res =  DBGet(DBQuery('SELECT
    SUM(srcg.weighted_gp/s.reporting_gp_scale) AS sum_weighted_factors,  COUNT(*) AS count_weighted_factors,                        
    SUM(srcg.unweighted_gp/srcg.gp_scale) AS sum_unweighted_factors, 
    COUNT(*) AS count_unweighted_factors,
   IF(ISNULL( sum(srcg.unweighted_gp) ),  (select SUM(sg.weighted_gp*sg.credit_earned) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\')/ (select sum(sg.credit_attempted) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\'),
                      IF(ISNULL( sum(srcg.weighted_gp) ), (select SUM(sg.unweighted_gp*sg.credit_earned) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\')/(select sum(sg.credit_attempted) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\'),
                         ( (select SUM(sg.unweighted_gp*sg.credit_attempted) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\')+ (select SUM(sg.weighted_gp*sg.credit_earned) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\'))/(select sum(sg.credit_attempted) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\')
                        )
      ) AS gpa,
    
   (select SUM(sg.weighted_gp*sg.credit_earned) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\')/(select sum(sg.credit_attempted) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' 
                                                   AND sg.gpa_cal=\'Y\' AND sg.weighted_gp  IS NOT NULL  AND sg.unweighted_gp IS NULL GROUP BY sg.student_id, sg.marking_period_id) AS weighted_gpa,
    (select SUM(sg.unweighted_gp*sg.credit_earned) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND sg.gpa_cal=\'Y\')/ (select sum(sg.credit_attempted) from student_report_card_grades sg where sg.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND sg.student_id=\'' . $stu_val['STUDENT_ID'] . '\'
                                                     AND sg.gpa_cal=\'Y\' AND sg.unweighted_gp  IS NOT NULL  AND sg.weighted_gp IS NULL GROUP BY sg.student_id, sg.marking_period_id) unweighted_gpa,
    eg.short_name AS grade_level_short FROM student_report_card_grades srcg
  INNER JOIN schools s ON s.id=srcg.school_id

  LEFT JOIN enroll_grade eg on eg.student_id=srcg.student_id AND eg.syear=srcg.syear AND eg.school_id=srcg.school_id
  WHERE  srcg.student_id=\'' . $stu_val['STUDENT_ID'] . '\' AND srcg.gp_scale<>0 AND srcg.gpa_cal=\'Y\' AND srcg.course_period_id IS NULL AND srcg.marking_period_id NOT LIKE \'E%\'
  GROUP BY srcg.marking_period_id,eg.short_name'));

  $stu_stat = DBGet(DBQuery('SELECT COUNT(*) AS COUNT FROM student_gpa_calculated WHERE marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND student_id=\'' . $stu_val['STUDENT_ID'] . '\''));

  if ($stu_stat[1]['COUNT'] == 0)
    DBQuery('INSERT INTO student_gpa_calculated(student_id,marking_period_id)
      VALUES(\'' . $stu_val['STUDENT_ID'] . '\',\'' . $stu_val['MARKING_PERIOD_ID'] . '\')');
  DBQuery('UPDATE student_gpa_calculated g
    INNER JOIN (
	SELECT s.student_id,
		SUM(s.weighted_gp/sc.reporting_gp_scale)/COUNT(*) AS cum_weighted_factor,
		SUM(s.unweighted_gp/s.gp_scale)/COUNT(*) AS cum_unweighted_factor
	FROM student_report_card_grades s
	INNER JOIN schools sc ON sc.id=s.school_id
	
	WHERE s.marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND s.course_period_id IS NULL AND s.gpa_cal=\'Y\' AND 
	s.student_id=\'' . $stu_val['STUDENT_ID'] . '\') gg ON gg.student_id=g.student_id
    SET g.cum_unweighted_factor=gg.cum_unweighted_factor
    WHERE g.student_id=\'' . $stu_val['STUDENT_ID'] . '\'');

  $stu_gpa_cal = DBGet(DBQuery('SELECT COUNT(*) AS COUNT FROM student_gpa_calculated WHERE marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND student_id=\'' . $stu_val['STUDENT_ID'] . '\''));
  if ($stu_gpa_cal[1]['COUNT'] != 0) {
    DBQuery('UPDATE student_gpa_calculated SET gpa=\'' . $res[1]['GPA'] . '\', weighted_gpa=\'' . $res[1]['WEIGHTED_GPA'] . '\',unweighted_gpa=\'' . $res[1]['UNWEIGHTED_GPA'] . '\' WHERE marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND student_id=\'' . $stu_val['STUDENT_ID'] . '\'');
  } else
    DBQuery('INSERT INTO student_gpa_calculated(student_id,marking_period_id,mp,gpa,weighted_gpa,unweighted_gpa,grade_level_short)
      VALUES(\'' . $stu_val['STUDENT_ID'] . '\',\'' . $stu_val['MARKING_PERIOD_ID'] . '\',\'' . $stu_val['MARKING_PERIOD_ID'] . '\',\'' . $res[1]['GPA'] . '\',\'' . $res[1]['WEIGHTED_GPA'] . '\',
        \'' . $res[1]['unweighted_gpa'] . '\',\'' . $res[1]['GRADE_LEVEL_SHORT'] . '\')');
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
        <td valign="middle"><span style="font-size:14px;">
        The grades for '
        . htmlspecialchars(GetMP($mp), ENT_QUOTES, 'UTF-8')
        . ' have been recalculated.</span></td></tr></table>';

} catch (Throwable $e) {

    error_log('GPA calculation failed: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to calculate GPA.');

}

unset($_REQUEST['modfunc']);