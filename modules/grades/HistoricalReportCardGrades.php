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
include('../../RedirectModulesInc.php');

// Restrict historical grade management to authorized administrators.
if (
    empty($_SESSION['STAFF_ID']) ||
    ($_SESSION['PROFILE'] ?? '') !== 'admin' ||
    !function_exists('User') ||
    !function_exists('AllowUse') ||
    !function_exists('AllowEdit') ||
    User('PROFILE') !== 'admin' ||
    !AllowUse('grades/HistoricalReportCardGrades.php') ||
    !AllowEdit('grades/HistoricalReportCardGrades.php')
) {
    http_response_code(403);
    exit('Access denied.');
}


// Generate a session-based CSRF token.
if (
    !isset($_SESSION['historical_report_card_csrf_token']) ||
    !is_string($_SESSION['historical_report_card_csrf_token']) ||
    $_SESSION['historical_report_card_csrf_token'] === ''
) {
    $_SESSION['historical_report_card_csrf_token'] =
        bin2hex(random_bytes(32));
}

$historicalCsrfToken = $_SESSION['historical_report_card_csrf_token'];

$requireHistoricalCsrf = static function () use ($historicalCsrfToken) {

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }

    $token = $_POST['historical_report_card_csrf_token'] ?? null;

    if (
        !is_string($token) ||
        !hash_equals($historicalCsrfToken, $token)
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }
};

include 'modules/grades/DeletePromptX.fnc.php';
DrawBC(""._gradebook." > " . ProgramTitle());
Search('student_id');

// $_REQUEST['SCHOOL_NAME'] = str_replace("'", "\'", $_REQUEST['SCHOOL_NAME']);
if (isset($_REQUEST['student_id'])) {
    $lookupStudentId = filter_var(
        $_REQUEST['student_id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    
    $lookupSchoolId = filter_var(
        UserSchool(),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    
    if ($lookupStudentId === false || $lookupSchoolId === false) {
        http_response_code(400);
        exit('Invalid student or school ID.');
    }
    
    $RET = DBGet(DBQueryPrepared(
        'SELECT s.FIRST_NAME, s.LAST_NAME,
            s.MIDDLE_NAME, s.NAME_SUFFIX, se.SCHOOL_ID
        FROM students s
        INNER JOIN student_enrollment se
            ON se.STUDENT_ID = s.STUDENT_ID
        WHERE s.STUDENT_ID = ?
        AND se.SCHOOL_ID = ?
        LIMIT 1',
        'ii',
        [$lookupStudentId, $lookupSchoolId]
    ));
    
    if (empty($RET)) {
        http_response_code(403);
        exit('Access denied to the selected student.');
    }

    $count_student_RET = DBGet(DBQuery('SELECT COUNT(*) AS NUM FROM students'));
    echo '<div class="panel panel-default">';
    if ($count_student_RET[1]['NUM'] > 1) {
        DrawHeader(''._selectedStudent.': ' . $RET[1]['FIRST_NAME'] . '&nbsp;' . ($RET[1]['MIDDLE_NAME'] ? $RET[1]['MIDDLE_NAME'] . ' ' : '') . $RET[1]['LAST_NAME'] . '&nbsp;' . $RET[1]['NAME_SUFFIX'], '<span class="heading-text"><A HREF=Modules.php?modname=' . $_REQUEST['modname'] . '&search_modfunc=list&next_modname=students/Student.php&ajax=true&bottom_back=true&return_session=true target=body><i class="icon-square-left"></i> '._backToStudentList.'</A></span><div class="btn-group heading-btn"><A HREF=Side.php?student_id=new&modcat=' . $_REQUEST['modcat'] . ' class="btn btn-danger btn-xs">'._deselect.'</A></div>');
    } else if ($count_student_RET[1]['NUM'] == 1) {
        DrawHeader(''._selectedStudent.': ' . $RET[1]['FIRST_NAME'] . '&nbsp;' . ($RET[1]['MIDDLE_NAME'] ? $RET[1]['MIDDLE_NAME'] . ' ' : '') . $RET[1]['LAST_NAME'] . '&nbsp;' . $RET[1]['NAME_SUFFIX'], '<div class="btn-group heading-btn"><A HREF=Side.php?student_id=new&modcat=' . $_REQUEST['modcat'] . ' class="btn btn-danger btn-xs">'._deselect.'</A></div>');
    }
    echo '</div>';
}
####################
if (UserStudentID()) {
    $student_id = filter_var(
        UserStudentID(),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $school_id = filter_var(
        UserSchool(),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($student_id === false || $school_id === false) {
        http_response_code(403);
        exit('Invalid student or school context.');
    }

    // Verify the selected student's school association.
    $studentAccess = DBQueryPrepared(
        'SELECT 1 FROM student_enrollment
        WHERE STUDENT_ID = ? AND SCHOOL_ID = ?
        LIMIT 1',
        'ii',
        [$student_id, $school_id]
    );

    $hasStudentAccess = $studentAccess->num_rows > 0;
    $studentAccess->free();

    if (!$hasStudentAccess) {
        http_response_code(403);
        exit('Access denied to the selected student.');
    }

    // Validate historical marking period parameters.
    $validateHistoricalMpId = static function ($value) {
        if ($value === null || $value === '') {
            return null;
        }

        $id = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]]
        );

        if ($id === false) {
            http_response_code(400);
            exit('Invalid marking period ID.');
        }

        return $id;
    };

    $requestedMpId = $validateHistoricalMpId(
        $_REQUEST['mp_id'] ?? null
    );

    $new_sms = $validateHistoricalMpId(
        $_REQUEST['new_sms'] ?? null
    );

    $mp_id = $requestedMpId;

    if (!isset($_REQUEST['mp_id'])) {

        $result = DBQueryPrepared(
            'SELECT hs.MARKING_PERIOD_ID
            FROM history_school hs
            INNER JOIN student_gpa_calculated sg
                ON sg.STUDENT_ID = hs.STUDENT_ID
                AND sg.MARKING_PERIOD_ID = hs.MARKING_PERIOD_ID
            INNER JOIN marking_periods mp
                ON mp.MARKING_PERIOD_ID = hs.MARKING_PERIOD_ID
            WHERE hs.STUDENT_ID = ?
            AND mp.SCHOOL_ID = ?
            ORDER BY hs.ID
            LIMIT 1',
            'ii',
            [$student_id, $school_id]
        );

        $currentRecord = $result->fetch_assoc();
        $result->free();

        $mp_id = $validateHistoricalMpId(
            $currentRecord['MARKING_PERIOD_ID'] ?? 0
        );
    }

    // Both regular and historical periods must belong to this school.
    foreach ([$mp_id, $new_sms] as $periodId) {

        if (!$periodId) {
            continue;
        }

        $result = DBQueryPrepared(
            'SELECT 1 FROM marking_periods
            WHERE MARKING_PERIOD_ID = ?
            AND SCHOOL_ID = ?
            LIMIT 1',
            'ii',
            [$periodId, $school_id]
        );

        $authorized = $result->num_rows > 0;
        $result->free();

        if (!$authorized) {
            http_response_code(403);
            exit('Access denied to the selected marking period.');
        }
    }

    $tab_id = $_REQUEST['tab_id'] ?? 'grades';

    if ($tab_id === '') {
        $tab_id = 'grades';
    }

    if (!in_array($tab_id, ['grades', 'credits'], true)) {
        http_response_code(400);
        exit('Invalid report card tab.');
    }
    if ($_REQUEST['modfunc'] == 'update' && $_REQUEST['removemp'] && $mp_id && DeletePromptX(
        _markingPeriod,
        'delete',
        'historical_report_card_csrf_token',
        $historicalCsrfToken
    )) {

        $requireHistoricalCsrf();

        if (empty($_POST['delete_ok'])) {
            http_response_code(403);
            exit('Invalid deletion confirmation.');
        }

        DBQueryPrepared(
            'UPDATE student_gpa_calculated
            SET cum_unweighted_factor = NULL
            WHERE student_id = ?
            AND marking_period_id = ?',
            'ii',
            [$student_id, $mp_id]
        );
        unset($mp_id);
    }
    if ($_REQUEST['modfunc'] == 'update' && !$_REQUEST['removemp']) {
        $requireHistoricalCsrf();

        if ($new_sms) {

            $res = DBQueryPrepared(
                'SELECT 1 FROM student_gpa_calculated
                WHERE student_id = ?
                AND marking_period_id = ?',
                'ii',
                [$student_id, $new_sms]
            );

            $rows = $res->num_rows;
            $res->free();

            if ($rows == 0) {

                DBQueryPrepared(
                    'INSERT INTO student_gpa_calculated
                    (student_id, marking_period_id)
                    VALUES (?, ?)',
                    'ii',
                    [$student_id, $new_sms]
                );

            } else {

                echo '<div class="alert alert-success alert-bordered">
                    <i class="icon-checkmark2"></i> '
                    . _thisMarkingPeriodsHasBeenUpdated
                    . '.</div>';
            }

            $mp_id = $new_sms;
        }
        $gradeLevel = $_REQUEST['SMS_GRADE_LEVEL'] ?? '';
        $schoolName = $_REQUEST['SCHOOL_NAME'] ?? '';

        if (!is_string($gradeLevel) || !is_string($schoolName)) {
            http_response_code(400);
            exit('Invalid historical school information.');
        }

        $gradeLevel = trim($gradeLevel);
        $schoolName = trim($schoolName);

        if (($gradeLevel !== '' || $schoolName !== '') && $mp_id) {

            if ($gradeLevel !== '') {

                DBQueryPrepared(
                    'UPDATE student_gpa_calculated
                    SET grade_level_short = ?
                    WHERE marking_period_id = ?
                    AND student_id = ?',
                    'sii',
                    [$gradeLevel, $mp_id, $student_id]
                );
            }

            $result = DBQueryPrepared(
                'SELECT 1 FROM history_school
                WHERE student_id = ?
                AND marking_period_id = ?',
                'ii',
                [$student_id, $mp_id]
            );

            $exists = $result->num_rows > 0;
            $result->free();

            if ($exists && $schoolName !== '') {

                DBQueryPrepared(
                    'UPDATE history_school
                    SET school_name = ?
                    WHERE marking_period_id = ?
                    AND student_id = ?',
                    'sii',
                    [$schoolName, $mp_id, $student_id]
                );

            } elseif (!$exists) {

                DBQueryPrepared(
                    'INSERT INTO history_school
                    (student_id, marking_period_id, school_name)
                    VALUES (?, ?, ?)',
                    'iis',
                    [
                        $student_id,
                        $mp_id,
                        $schoolName === '' ? null : $schoolName
                    ]
                );
            }
        }
        $submittedRows = $_POST['values'] ?? [];

        if (!is_array($submittedRows)) {
            http_response_code(400);
            exit('Invalid grade data.');
        }

        $allowedColumns = [
            'COURSE_CODE',
            'COURSE_TITLE',
            'GRADE_PERCENT',
            'GRADE_LETTER',
            'UNWEIGHTED_GP',
            'WEIGHTED_GP',
            'GP_SCALE',
            'GPA_CAL',
            'CREDIT_ATTEMPTED',
            'CREDIT_EARNED'
        ];

        $gradeQueries = [];

        foreach ($submittedRows as $id => $columns) {

            if (!$mp_id || !is_array($columns)) {
                http_response_code(400);
                exit('Invalid grade record.');
            }

            foreach ($columns as $column => $value) {
                if (
                    !in_array($column, $allowedColumns, true) ||
                    !is_scalar($value)
                ) {
                    http_response_code(400);
                    exit('Invalid grade field.');
                }
            }

            $isNew = ($id === 'new');
            $currentRecord = [];
            $changes = [];

            if (!$isNew) {

                $recordId = filter_var(
                    $id,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if ($recordId === false) {
                    http_response_code(400);
                    exit('Invalid grade record ID.');
                }

                $result = DBQueryPrepared(
                    'SELECT
                        COALESCE(UNWEIGHTED_GP, WEIGHTED_GP) AS GP,
                        CREDIT_ATTEMPTED,
                        CREDIT_EARNED
                    FROM student_report_card_grades
                    WHERE ID = ?
                    AND STUDENT_ID = ?
                    AND SCHOOL_ID = ?
                    AND MARKING_PERIOD_ID = ?
                    AND COURSE_PERIOD_ID IS NULL',
                    'iiii',
                    [$recordId, $student_id, $school_id, $mp_id]
                );

                $currentRecord = $result->fetch_assoc();
                $result->free();

                if (!$currentRecord) {
                    http_response_code(403);
                    exit('Access denied to the grade record.');
                }
            }

                foreach ($columns as $column => $value) {

                if (in_array(
                    $column,
                    ['UNWEIGHTED_GP', 'WEIGHTED_GP', 'GPA_CAL'],
                    true
                )) {
                        continue;
                }

                if ($isNew && trim((string)$value) === '') {
                    continue;
                }

                $changes[$column] = $value === '' ? null : $value;
            }

            if (
                $isNew &&
                empty($changes) &&
                ($columns['UNWEIGHTED_GP'] ?? '') === ''
            ) {
                continue;
            }

            $attempted = array_key_exists('CREDIT_ATTEMPTED', $changes)
                ? $changes['CREDIT_ATTEMPTED']
                : ($currentRecord['CREDIT_ATTEMPTED'] ?? null);

            $earned = array_key_exists('CREDIT_EARNED', $changes)
                ? $changes['CREDIT_EARNED']
                : ($currentRecord['CREDIT_EARNED'] ?? null);

            if (
                ($attempted !== null && !is_numeric($attempted)) ||
                ($earned !== null && !is_numeric($earned))
            ) {
                http_response_code(400);
                exit('Invalid credit value.');
            }

            if (
                $earned !== null &&
                (float)$earned != 0 &&
                ($attempted === null || (float)$earned != (float)$attempted)
            ) {
                echo '<div class="alert bg-danger">'
                    . _creditEarnedCanBeOnlyEqualToCreditAttemptedOrEqualTo_0
                    . '.</div>';

                $gradeQueries = [];
                break;
            }

            if ($tab_id === 'grades') {

                $gp = $columns['UNWEIGHTED_GP']
                    ?? ($currentRecord['GP'] ?? null);

                if ($gp === '') {
                    $gp = $currentRecord['GP'] ?? null;
                }

                if (($columns['WEIGHTED_GP'] ?? '') === 'Y') {
                    $changes['WEIGHTED_GP'] = $gp;
                    $changes['UNWEIGHTED_GP'] = null;
                    } else {
                    $changes['UNWEIGHTED_GP'] = $gp;
                    $changes['WEIGHTED_GP'] = null;
                    }

                $changes['GPA_CAL'] =
                    ($columns['GPA_CAL'] ?? '') === 'Y' ? 'Y' : null;
                }

            if (empty($changes)) {
                        continue;
            }

            if (!$isNew) {

                if (($_POST['S1'] ?? '') !== 'Save') {
                    continue;
                }

                $assignments = [];

                foreach (array_keys($changes) as $column) {
                    $assignments[] = '`' . $column . '` = ?';
                }

                $sql = 'UPDATE student_report_card_grades SET '
                    . implode(', ', $assignments)
                    . ' WHERE ID = ?
                        AND STUDENT_ID = ?
                        AND SCHOOL_ID = ?
                        AND MARKING_PERIOD_ID = ?
                        AND COURSE_PERIOD_ID IS NULL';

                $types = str_repeat('s', count($changes)) . 'iiii';

                $params = array_merge(
                    array_values($changes),
                    [$recordId, $student_id, $school_id, $mp_id]
                );

            } else {

                $fields = array_merge(
                    ['SCHOOL_ID', 'SYEAR', 'STUDENT_ID', 'MARKING_PERIOD_ID'],
                    array_keys($changes)
                );

                $params = array_merge(
                    [$school_id, UserSyear(), $student_id, $mp_id],
                    array_values($changes)
                );

                $types = 'iiii' . str_repeat('s', count($changes));

                $sql = 'INSERT INTO student_report_card_grades ('
                    . implode(', ', $fields)
                    . ') VALUES ('
                    . implode(', ', array_fill(0, count($params), '?'))
                    . ')';
            }

            $gradeQueries[] = [$sql, $types, $params];
        }

        foreach ($gradeQueries as [$sql, $types, $params]) {
            DBQueryPrepared($sql, $types, $params);
        }

        unset($_REQUEST['modfunc']);

        $stu_val['STUDENT_ID'] = $student_id;
        $stu_val['MARKING_PERIOD_ID'] = $mp_id;
        $res = DBGet(DBQuery('SELECT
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
            DBQuery('INSERT INTO student_gpa_calculated (student_id,marking_period_id) VALUES(\'' . $stu_val['STUDENT_ID'] . '\',\'' . $stu_val['MARKING_PERIOD_ID'] . '\')');

        DBQueryPrepared(
            'UPDATE student_gpa_calculated g
            INNER JOIN (
        	SELECT s.student_id,
                    SUM(s.weighted_gp/sc.reporting_gp_scale)/COUNT(*)
                        AS cum_weighted_factor,
                    SUM(s.unweighted_gp/s.gp_scale)/COUNT(*)
                        AS cum_unweighted_factor
        	FROM student_report_card_grades s
                INNER JOIN schools sc ON sc.id = s.school_id
                WHERE s.marking_period_id = ?
                AND s.course_period_id IS NULL
                AND s.gpa_cal = "Y"
                AND s.student_id = ?
                AND s.school_id = ?
                GROUP BY s.student_id
            ) gg ON gg.student_id = g.student_id
            SET g.cum_unweighted_factor = gg.cum_unweighted_factor
            WHERE g.student_id = ?
            AND g.marking_period_id = ?',
            'iiiii',
            [$mp_id, $student_id, $school_id, $student_id, $mp_id]
        );

        $stu_gpa_cal = DBGet(DBQuery('SELECT COUNT(*) AS COUNT FROM student_gpa_calculated WHERE marking_period_id=\'' . $stu_val['MARKING_PERIOD_ID'] . '\' AND student_id=\'' . $stu_val['STUDENT_ID'] . '\''));

        if ($stu_gpa_cal[1]['COUNT'] != 0) {
            $forceGradeLevel = '';

            if (isset($_REQUEST['mp_id']) && $_REQUEST['mp_id'] != '' && isset($_REQUEST['SMS_GRADE_LEVEL']) && $_REQUEST['SMS_GRADE_LEVEL'] != '') {
                $checkMPType = DBGet(DBQueryPrepared(
                    'SELECT mp_source FROM marking_periods
                    WHERE marking_period_id = ?
                    AND SCHOOL_ID = ?',
                    'ii',
                    [$requestedMpId, $school_id]
                ));

                if ($checkMPType[1]['MP_SOURCE'] == 'History')
                    $forceGradeLevel = $gradeLevel;
            }

            DBQueryPrepared(
                'UPDATE student_gpa_calculated
                SET gpa = ?,
                    weighted_gpa = ?,
                    unweighted_gpa = ?,
                    grade_level_short = COALESCE(?, grade_level_short)
                WHERE marking_period_id = ?
                AND student_id = ?',
                'ssssii',
                [
                    $res[1]['GPA'] ?? null,
                    $res[1]['WEIGHTED_GPA'] ?? null,
                    $res[1]['UNWEIGHTED_GPA'] ?? null,
                    $forceGradeLevel === '' ? null : $forceGradeLevel,
                    $mp_id,
                    $student_id
                ]
            );
        } else
            DBQuery('INSERT INTO student_gpa_calculated(student_id,marking_period_id,mp,gpa,weighted_gpa,unweighted_gpa,grade_level_short) VALUES(\'' . $stu_val['STUDENT_ID'] . '\',\'' . $stu_val['MARKING_PERIOD_ID'] . '\',\'' . $stu_val['MARKING_PERIOD_ID'] . '\',\'' . $res[1]['GPA'] . '\',\'' . $res[1]['WEIGHTED_GPA'] . '\',\'' . $res[1]['unweighted_gpa'] . '\',\'' . $res[1]['GRADE_LEVEL_SHORT'] . '\')');


        unset($stu_val);
    }
    if (($_REQUEST['modfunc'] ?? '') === 'remove') {

        $recordId = filter_var(
            $_REQUEST['id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($recordId === false || !$mp_id) {
            http_response_code(400);
            exit('Invalid grade record.');
        }

        $result = DBQueryPrepared(
            'SELECT 1 FROM student_report_card_grades
            WHERE ID = ?
            AND STUDENT_ID = ?
            AND SCHOOL_ID = ?
            AND MARKING_PERIOD_ID = ?
            AND COURSE_PERIOD_ID IS NULL',
            'iiii',
            [$recordId, $student_id, $school_id, $mp_id]
        );

        $authorized = $result->num_rows > 0;
        $result->free();

        if (!$authorized) {
            http_response_code(403);
            exit('Access denied to the grade record.');
        }

        if (DeletePromptX(
            _studentGrade,
            'delete',
            'historical_report_card_csrf_token',
            $historicalCsrfToken
        )) {

            $requireHistoricalCsrf();


            if (
                ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
                empty($_POST['delete_ok'])
            ) {
                http_response_code(405);
                exit('Method not allowed.');
            }

            DBQueryPrepared(
                'DELETE FROM student_report_card_grades
                WHERE ID = ?
                AND STUDENT_ID = ?
                AND SCHOOL_ID = ?
                AND MARKING_PERIOD_ID = ?
                AND COURSE_PERIOD_ID IS NULL',
                'iiii',
                [$recordId, $student_id, $school_id, $mp_id]
            );
        }
    }
    if (!$_REQUEST['modfunc']) {
        $stuRET = DBGet(DBQuery('SELECT LAST_NAME, FIRST_NAME, MIDDLE_NAME, NAME_SUFFIX from students where STUDENT_ID = ' . $student_id . ''));
        $stuRET = $stuRET[1];
        $displayname = $stuRET['LAST_NAME'] . (($stuRET['NAME_SUFFIX']) ? $stuRET['suffix'] . ' ' : '') . ', ' . $stuRET['FIRST_NAME'] . ' ' . $stuRET['MIDDLE_NAME'];



        // $gquery = 'SELECT mp.syear, mp.marking_period_id as mp_id, mp.title as mp_name, mp.post_end_date as posted, sgc.grade_level_short as GRADE_LEVEL, 
        // sgc.weighted_gpa, sgc.unweighted_gpa
        // FROM marking_periods mp, student_gpa_calculated sgc, schools s
        // WHERE sgc.marking_period_id = mp.marking_period_id and
        //      s.id = mp.school_id and sgc.student_id = ' . $student_id . ' AND mp.marking_period_id IN (SELECT marking_period_id FROM  history_marking_periods)
        // AND mp.school_id = \'' . UserSchool() . '\' order by mp.post_end_date';

        $gquery = 'SELECT mp.syear, mp.marking_period_id as mp_id, mp.title as mp_name, mp.post_end_date as posted, sgc.grade_level_short as GRADE_LEVEL, 
        sgc.weighted_gpa, sgc.unweighted_gpa
        FROM marking_periods mp, student_gpa_calculated sgc, schools s
        WHERE sgc.marking_period_id = mp.marking_period_id and
            s.id = mp.school_id and sgc.student_id = ' . $student_id . ' 
        AND mp.school_id = \'' . UserSchool() . '\' order by mp.syear, mp.post_end_date';

        $GRET = DBGet(DBQuery($gquery));


        //$last_posted = _null;
        $gmp = array(); //grade marking_periodso
        $grecs = array();  //grade records
        if ($GRET) {
            foreach ($GRET as $rec) {
                if ($mp_id == null || $mp_id == $rec['MP_ID']) {
                    $mp_id = $rec['MP_ID'];
                    $gmp[$rec['MP_ID']] = array('schoolyear' => formatSyear($rec['SYEAR']),
                        'mp_name' => $rec['MP_NAME'],
                        'grade_level' => $rec['GRADE_LEVEL'],
                        'weighted_cum' => $rec['WEIGHTED_CUM'],
                        'unweighted_cum' => $rec['UNWEIGHTED_CUM'],
                        'weighted_gpa' => $rec['WEIGHTED_GPA'],
                        'unweighted_gpa' => $rec['UNWEIGHTED_GPA'],
                        'gpa' => $rec['GPA']);
                }
                if ($mp_id != $rec['MP_ID']) {
                    $gmp[$rec['MP_ID']] = array('schoolyear' => formatSyear($rec['SYEAR']),
                        'mp_name' => $rec['MP_NAME'],
                        'grade_level' => $rec['GRADE_LEVEL'],
                        'weighted_cum' => $rec['WEIGHTED_CUM'],
                        'unweighted_cum' => $rec['UNWEIGHTED_CUM'],
                        'weighted_gpa' => $rec['WEIGHTED_GPA'],
                        'unweighted_gpa' => $rec['UNWEIGHTED_GPA'],
                        'gpa' => $rec['GPA']);
                }
            }
        } else {


            $mp_id = 0;
        }

        if ($mp_id)
            $historyschool = DBGet(DBQuery('SELECT SCHOOL_NAME  from history_school where STUDENT_ID = ' . $student_id . ' and marking_period_id=' . $mp_id . ' '));

        $mpselect = "<FORM class=\"form-horizontal\" action=Modules.php?modname=$_REQUEST[modname]&tab_id=" . $_REQUEST['tab_id'] . " method=POST id=F2 name=F2>";
        $mpselect .= "<SELECT class=\"form-control\" name=mp_id onchange='this.form.submit();'>";
        foreach ($gmp as $id => $mparray) {
            $mpselect .= "<OPTION value=" . $id . (($id == $mp_id) ? ' SELECTED' : '') . ">" . $mparray['schoolyear'] . ' | ' . $mparray['mp_name'] . "</OPTION>";
        }
        $mpselect .= "<OPTION value=0 " . (($mp_id == '0') ? ' SELECTED' : '') . ">"._addAnotherMarkingPeriod."</OPTION>";
        $mpselect .= '</SELECT>';

        echo '</FORM>';

        echo '<div class="panel">';
        echo "<FORM action=Modules.php?modname=" . strip_tags(trim($_REQUEST[modname])) . "&modfunc=update&tab_id=" . strip_tags(trim($_REQUEST['tab_id'])) . "&mp_id=$mp_id method=POST>";
        echo '<input type="hidden" name="historical_report_card_csrf_token" value="'
            . htmlspecialchars($historicalCsrfToken, ENT_QUOTES, 'UTF-8')
            . '">';

        $sms_grade_level = TextInput($gmp[$mp_id]['grade_level'], "SMS_GRADE_LEVEL", "", 'size=25  class=form-control', false);

        $preSelectedGradeLevel = '';

        if ($mp_id != '0') {
            $findMP = DBGet(DBQuery('SELECT mp_source, syear, school_id FROM marking_periods WHERE marking_period_id = ' . $mp_id));

            if ($findMP[1]['MP_SOURCE'] == 'openSIS') {
                $findStudentGradelevel = DBGet(DBQuery('SELECT * FROM enroll_grade WHERE syear = ' . $findMP[1]['SYEAR'] . ' AND school_id = ' . $findMP[1]['SCHOOL_ID'] . ' AND student_id = ' . UserStudentID()));

                if (!empty($findStudentGradelevel)) {
                    $schoolinfo = DBGET(DBQUERY('SELECT * FROM schools WHERE ID = ' . $findMP[1]['SCHOOL_ID']));
                    $schoolinfo = $schoolinfo[1];

                    $preSelectedGradeLevel = NoInput($findStudentGradelevel[1]['SHORT_NAME']);
                    
                    $preSelectedGradeLevel .= '<div class="help-block">You cannot change the Grade Level as the student is already in this Grade Level in ' . $schoolinfo['TITLE'] . ' for ' . $gmp[$mp_id]['schoolyear'] . '.</div>';
                }
            }
        }

        if ($preSelectedGradeLevel != '')
            $sms_grade_level = $preSelectedGradeLevel;

        $stu_img_info = [];
        if (UserStudentID()) {
            $stu_img_info = DBGet(DBQuery('SELECT * FROM user_file_upload WHERE USER_ID=' . UserStudentID() . ' AND PROFILE_ID=3 AND SCHOOL_ID=' . UserSchool() . ' AND FILE_INFO=\'stuimg\' AND ID = (SELECT MAX(ID) AS LATEST_UPLOADED_IMG FROM user_file_upload WHERE USER_ID=' . UserStudentID() . ' AND PROFILE_ID=3)'));
        }

        echo '<div class="panel-body alpha-grey">';

        echo '<div class="media">';
        echo '<div class="media-left"><div class="profile-thumb"><img src="' . (count($stu_img_info) > 0 && $stu_img_info[1]['CONTENT'] != '' ? 'data:image/jpeg;base64,' . base64_encode($stu_img_info[1]['CONTENT']) : 'assets/images/placeholder.jpg') . '" class="img-circle" alt=""></div></div>';
        echo '<div class="media-body">';
        echo '<h1 class="no-margin-top">' . $displayname . '</h1>';
        echo '<div class="row">';
        echo '<div class="col-md-4">';
        echo '<h5><b>'._weightedGpa.' :</b> <span class="text-primary">' . sprintf('%0.2f', $gmp[$mp_id]['weighted_gpa']) . '</span></h5>';
        echo '</div>'; //.col-md-4
        echo '<div class="col-md-4">';
        echo '<h5><b>'._unweightedGpa.' :</b> <span class="text-primary">' . sprintf('%0.2f', $gmp[$mp_id]['unweighted_gpa']) . '</span></h5>';
        echo '</div>'; //.col-md-4
        echo '</div>'; //.row
        echo '</div>'; //.media-body
        echo '</div>'; //.media

        echo '</div>'; //.panel-body
        echo '<hr class="no-margin" />';
        echo '<div class="panel-body">';

        if ($mp_id == "0") {
            $syear = UserSyear();
            $sql = 'SELECT MARKING_PERIOD_ID, SYEAR, TITLE, POST_END_DATE FROM marking_periods WHERE SCHOOL_ID = \'' . UserSchool() .
                    '\' AND MARKING_PERIOD_ID NOT IN (SELECT MARKING_PERIOD_ID FROM history_marking_periods) ORDER BY SYEAR, POST_END_DATE';
            $MPRET = DBGet(DBQuery($sql));

            $hist_mp_sql = 'SELECT MARKING_PERIOD_ID, SYEAR, TITLE, POST_END_DATE FROM marking_periods WHERE SCHOOL_ID = \'' . UserSchool() .
                    '\' AND MARKING_PERIOD_ID IN (SELECT MARKING_PERIOD_ID FROM history_marking_periods) ORDER BY SYEAR, POST_END_DATE';
            $HIST_MPRET = DBGet(DBQuery($hist_mp_sql));

            if ($MPRET || $HIST_MPRET) {
                $mpoptions = array();
                foreach ($MPRET as $id => $mp) {
                    $mpoptions[$mp['MARKING_PERIOD_ID']] = formatSyear($mp['SYEAR']) . ' | ' . $mp['TITLE'];
                }

                $hist_mpoptions = array();
                foreach ($HIST_MPRET as $hid => $hmp) {
                    $hist_mpoptions[$hmp['MARKING_PERIOD_ID']] = formatSyear($hmp['SYEAR']) . ' | ' . $hmp['TITLE'];
                }

                $yearGradelevelInfo = [];

                foreach ($MPRET as $oneSchoolMp) {
                    $yearGradelevelInfo[$oneSchoolMp['MARKING_PERIOD_ID']] = [];

                    $gradelevelInfo = DBGet(DBQuery('SELECT eg.short_name, eg.title, s.title AS school_name FROM `enroll_grade` eg LEFT JOIN schools s ON eg.school_id = s.id WHERE eg.`student_id` = ' . UserStudentID() . ' AND eg.syear = ' . $oneSchoolMp['SYEAR']));

                    if (count($gradelevelInfo) > 0) {
                        $yearGradelevelInfo[$oneSchoolMp['MARKING_PERIOD_ID']]['grade_level'] = $gradelevelInfo[1]['SHORT_NAME'];
                        $yearGradelevelInfo[$oneSchoolMp['MARKING_PERIOD_ID']]['school_name'] = $gradelevelInfo[1]['SCHOOL_NAME'];
                    }
                }

                $yearGradelevelInfoJSON = json_encode($yearGradelevelInfo);

                $new_MP_RET_OPT = '<select name="new_sms" class="form-control" onchange="autoset_gradelevel(this)">';
                $new_MP_RET_OPT .= '<option value="0" disabled selected>' . _select . '</option>';
                
                if (count($MPRET) > 0) {
                    $new_MP_RET_OPT .= '<option value="0" disabled>▼ ' . _schoolMarkingPeriods . '</option>';

                    foreach ($mpoptions as $s_mp_key => $s_mp_val) {
                        $new_MP_RET_OPT .= '<option value="' . $s_mp_key . '">' . $s_mp_val . '</option>';
                    }
                }

                if (count($HIST_MPRET) > 0) {
                    $new_MP_RET_OPT .= '<option value="0" disabled>▼ ' . _historyMarkingPeriods . '</option>';

                    foreach ($hist_mpoptions as $h_mp_key => $h_mp_val) {
                        $new_MP_RET_OPT .= '<option value="' . $h_mp_key . '">' . $h_mp_val . '</option>';
                    }
                }

                $new_MP_RET_OPT .= '</select>';
                $curerntSchool = DBGet(DBQuery("SELECT title FROM schools WHERE id = ".UserSchool()));

                echo '<div class="form-group">';
                // echo '<div class="col-md-4"><label class="control-label">'._newMarkingPeriod.'</label>' . SelectInput(null, 'new_sms', '', $mpoptions, false, $extra) . '</div>';
                echo '<div class="col-md-4"><label class="control-label">'._newMarkingPeriod.':</label>' . $new_MP_RET_OPT . '<div id="gradelevelData" class="hidden">' . $yearGradelevelInfoJSON . '</div></div>';
                // echo '<div class="col-md-4"><label class="control-label">'._schoolName.':</label>' . TextInput($historyschool[1]['school_name'], "SCHOOL_NAME", "", 'size=35  class=form-control ') . '</div>';
                $schoolName = $historyschool[1]['school_name'] == "" ? $curerntSchool[1]['TITLE'] : $historyschool[1]['school_name'];
                echo '
                <div class="col-md-4">
                    <label class="control-label">' . _schoolName . ':</label>
                    <input type="text" id="inputSCHOOL_NAME" name="SCHOOL_NAME" value="' . htmlspecialchars($schoolName) . '" size="35" class="form-control" />
                </div>';
                echo '<div id="gradeLevelArea" class="col-md-4"><label class="control-label">'._gradeLevel.':</label>' . $sms_grade_level . '</div>';
                echo '</div>';
            }
        } else {


            $selectedmp = $mp_id;

            if ($historyschool[1]['SCHOOL_NAME'])
                $school_name = $historyschool[1]['SCHOOL_NAME'];
            else {
                $get_schoolid = DBGet(DBQuery("SELECT school_id FROM  marking_periods  WHERE marking_period_id = $selectedmp"));
                if ($get_schoolid[1]['SCHOOL_ID']) {
                    $get_school_name = DBGet(DBQuery('SELECT title FROM  schools  WHERE id = \'' . $get_schoolid[1]['SCHOOL_ID'] . '\''));
                    $school_name = $get_school_name[1]['TITLE'];
                }
            }
            echo '<div class="form-group clearfix">';
            echo '<div class="col-md-4"><label class="control-label">'._gradeLevel.':</label>' . $sms_grade_level . '</div>';
            echo '<div class="col-md-4"><label class="control-label">'.ucwords(strtolower(_selectMarkingPeriod)).':</label>' . $mpselect . '</div>';
            echo '<div class="col-md-4"><label class="control-label">'._schoolName.':</label>' . TextInput($school_name, "SCHOOL_NAME", "", 'size=35  class=form-control') . '</div>';
            echo '</div>';
            
            $sql = 'SELECT ID,COURSE_CODE,COURSE_TITLE,GRADE_PERCENT,GRADE_LETTER,
                    IF(ISNULL(UNWEIGHTED_GP),  WEIGHTED_GP,UNWEIGHTED_GP ) AS GP,WEIGHTED_GP as WEIGHTED_GP,
                    GP_SCALE,GPA_CAL,CREDIT_ATTEMPTED,CREDIT_EARNED,CREDIT_CATEGORY
                       FROM student_report_card_grades WHERE STUDENT_ID = ' . $student_id . ' AND COURSE_PERIOD_ID IS NULL AND MARKING_PERIOD_ID = ' . $selectedmp . ' ORDER BY ID';

            //build forms based on tab selected

            $functions = array(
                'COURSE_CODE' => 'makeTextInput',
                'COURSE_TITLE' => 'makeTextInput',
                'GRADE_PERCENT' => 'makeTextInput',
                'GRADE_LETTER' => 'makeTextInput',
                'GP' => 'makeTextInput',
                'WEIGHTED_GP' => 'makeCheckboxInput',
                'GP_SCALE' => 'makeTextInput',
                'GPA_CAL' => 'makeCheckboxInput',
                'CREDIT_ATTEMPTED' => 'makeTextInput',
                'CREDIT_EARNED' => 'makeTextInput'
            );
            $LO_columns = array(
                'COURSE_CODE' =>_code,
                'COURSE_TITLE' => str_replace(':', '', _courseName),
                'GRADE_PERCENT' =>_percentage,
                'GRADE_LETTER' =>_letterGrade,
                'GP' =>_gpValue,
                'GPA_CAL' =>_calculateGpa,
                'WEIGHTED_GP' =>_weightedGp,
                'GP_SCALE' =>_gradeScale,
                'CREDIT_ATTEMPTED' =>_creditAttempted,
                'CREDIT_EARNED' =>_creditEarned,
            );
            $link['add']['html'] = array('COURSE_CODE' => makeTextInput('', 'COURSE_CODE'),
                'COURSE_TITLE' => makeTextInput('', 'COURSE_TITLE'),
                'GRADE_PERCENT' => makeTextInput('', 'GRADE_PERCENT'),
                'GRADE_LETTER' => makeTextInput('', 'GRADE_LETTER'),
                'GP' => makeTextInput('', 'GP'),
                'WEIGHTED_GP' => makeCheckboxInput('', 'WEIGHTED_GP'),
                'GP_SCALE' => makeTextInput('', 'GP_SCALE'),
                'GPA_CAL' => makeCheckboxInput('', 'GPA_CAL'),
                'CREDIT_ATTEMPTED' => makeTextInput('', 'CREDIT_ATTEMPTED'),
                'CREDIT_EARNED' => makeTextInput('', 'CREDIT_EARNED')
            );

            $link['remove']['link'] = "Modules.php?modname=$_REQUEST[modname]&modfunc=remove&mp_id=$mp_id";
            $link['remove']['variables'] = array('id' => 'ID');
            $link['add']['html']['remove'] = button('add');
            if ($mp_id) {
                $LO_ret = DBGet(DBQuery($sql), $functions);

                ListOutput($LO_ret, $LO_columns, '', '', $link, array(), array('count' =>true, 'download' =>true, 'search' =>true));
            }
            $his_id_arr = array();
            foreach ($LO_ret as $ti => $td) {
                array_push($his_id_arr, $td[ID]);
            }
            $his_id = implode(',', $his_id_arr);
        }
        
        echo '</div>'; //.panel-body
        
        echo '<div class="panel-footer text-right p-r-20">';
        echo SubmitButton(_save, 'S1', 'class="btn btn-primary" onclick="self_disable(this);"');
        echo '</div>'; //.panel-footer
        echo '</div>'; //.panel
        echo '</FORM>';
    }
}

function makeTextInput($value, $name) {
    global $THIS_RET;

    if ($THIS_RET['ID'])
        $id = $THIS_RET['ID'];
    else
        $id = 'new';
    if ($name == 'COURSE_TITLE')
        $extra = 'size=25 maxlength=25 class=form-control';
    elseif ($name == 'COURSE_CODE')
        $extra = 'size=10 maxlength=20 class=form-control';
    elseif ($name == 'GRADE_PERCENT')
        $extra = 'size=6 maxlength=6 class=form-control ' . (trim($value) != '' ? 'onkeydown=\"return numberOnlyMod(event);\"' : 'onkeydown="return numberOnlyMod(event);"');
    elseif ($name == 'GRADE_LETTER')
        $extra = 'size=5 maxlength=5 class=form-control';
    elseif ($name == 'GP_SCALE' || $name == 'CREDIT_ATTEMPTED' || $name == 'CREDIT_EARNED')
        $extra = 'size=6 maxlength=6 class=form-control ' . (trim($value) != '' ? 'onkeydown=\"return numberOnlyMod(event);\"' : 'onkeydown="return numberOnlyMod(event);"');
    elseif ($name == 'GP') {
        $name = 'UNWEIGHTED_GP';
        $extra = 'size=5 maxlength=5 class=form-control ' . (trim($value) != '' ? 'onkeydown=\"return numberOnlyMod(event);\"' : 'onkeydown="return numberOnlyMod(event);"');
    } else
        $extra = 'size=10 maxlength=10 class=form-control';

    return TextInput($value, "values[$id][$name]", '', $extra);
}

function formatSyear($value) {
    return substr($value, 2) . '-' . substr($value + 1, 2);
}

function makeCheckboxInput($value, $name) {
    global $THIS_RET;

    if ($THIS_RET['ID'])
        $id = $THIS_RET['ID'];
    else
        $id = 'new';

    if ($THIS_RET['WEIGHTED_GP'] != NULL)
        $yes = 'Yes';
    elseif ($THIS_RET['GPA_CAL'] != NULL)
        $yes = 'Yes';
    else
        $no = 'No';
    if ($THIS_RET['GPA_CAL'] == NULL)   //
        return CheckboxInput($value, 'values[' . $id . '][' . $name . ']', '', '', ($id == 'new' ? true : false), $yes, $no, false);
    else
        return '<input type=hidden name=values[' . $id . '][' . $name . '] value="' . $value . '" />' . CheckboxInput($value, 'values[' . $id . '][' . $name . ']', '', '', ($id == 'new' ? true : false), $yes, $no, false);
}

?>
