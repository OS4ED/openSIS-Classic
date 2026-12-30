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

// Restrict report card grade management to authorized administrators.
if (
    empty($_SESSION['STAFF_ID']) ||
    ($_SESSION['PROFILE'] ?? '') !== 'admin' ||
    !function_exists('User') ||
    !function_exists('AllowUse') ||
    !function_exists('AllowEdit') ||
    User('PROFILE') !== 'admin' ||
    !AllowUse('grades/EditReportCardGrades.php') ||
    !AllowEdit('grades/EditReportCardGrades.php')
) {
    http_response_code(403);
    exit('Access denied.');
}


// Generate a session-based CSRF token.
if (
    !isset($_SESSION['report_card_csrf_token']) ||
    !is_string($_SESSION['report_card_csrf_token']) ||
    $_SESSION['report_card_csrf_token'] === ''
) {
    $_SESSION['report_card_csrf_token'] = bin2hex(random_bytes(32));
}

$reportCardCsrfToken = $_SESSION['report_card_csrf_token'];

// Validate all grade modification requests.
$requireReportCardCsrf = static function () use ($reportCardCsrfToken) {

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }

    $token = $_POST['report_card_csrf_token'] ?? null;

    if (
        !is_string($token) ||
        !hash_equals($reportCardCsrfToken, $token)
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }
};

// Validate marking period request parameters before use.
$validateMarkingPeriodId = static function ($value) {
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

$mp_id = $validateMarkingPeriodId($_REQUEST['mp_id'] ?? null);
$new_sms = $validateMarkingPeriodId($_REQUEST['new_sms'] ?? null);



include 'modules/grades/DeletePromptX.fnc.php';
try {
DrawBC(""._gradebook." > " . ProgramTitle());
Search('student_id');
echo '<style type="text/css">#div_margin { margin-top:-20px; _margin-top:-1px; }</style>';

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
    if ($count_student_RET[1]['NUM'] > 1) {
        echo '<div class="panel">';
        DrawHeader(''._selectedStudent.' : ' . $RET[1]['FIRST_NAME'] . '&nbsp;' . ($RET[1]['MIDDLE_NAME'] ? $RET[1]['MIDDLE_NAME'] . ' ' : '') . $RET[1]['LAST_NAME'] . '&nbsp;' . $RET[1]['NAME_SUFFIX'], '<span class="heading-text"><A HREF=Modules.php?modname=' . $_REQUEST['modname'] . '&search_modfunc=list&next_modname=Students/Student.php&ajax=true&bottom_back=true&return_session=true target=body><i class="icon-square-left"></i> ' . _backToStudentList . '</A></span><div class="btn-group heading-btn"><A HREF=Side.php?student_id=new&modcat=' . $_REQUEST['modcat'] . ' class="btn btn-danger btn-xs">' . _deselect . '</A></div>');

        echo '</div>';
    } else if ($count_student_RET[1]['NUM'] == 1) {
        echo '<div class="panel">';
        DrawHeader(''._selectedStudent.' : ' . $RET[1]['FIRST_NAME'] . '&nbsp;' . ($RET[1]['MIDDLE_NAME'] ? $RET[1]['MIDDLE_NAME'] . ' ' : '') . $RET[1]['LAST_NAME'] . '&nbsp;' . $RET[1]['NAME_SUFFIX'], '<div class="btn-group heading-btn"><A HREF=Side.php?student_id=new&modcat=' . $_REQUEST['modcat'] . ' class="btn btn-danger btn-xs">' . _deselect . '</A></div>');
        echo '</div>';
    }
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

        // Verify that the student belongs to the selected school.
        $studentAccess = DBQueryPrepared(
            'SELECT 1
            FROM student_enrollment
            WHERE STUDENT_ID = ?
            AND SCHOOL_ID = ?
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

        
        // Verify that requested marking periods belong to the school.
        foreach ([$mp_id, $new_sms] as $requestedMpId) {

            // Zero or null means no marking period is selected.
            if (!$requestedMpId) {
                continue;
            }

            $markingPeriodAccess = DBQueryPrepared(
                'SELECT 1
                FROM marking_periods
                WHERE MARKING_PERIOD_ID = ?
                AND SCHOOL_ID = ?
                LIMIT 1',
                'ii',
                [$requestedMpId, $school_id]
            );

            $hasMarkingPeriodAccess = $markingPeriodAccess->num_rows > 0;
            $markingPeriodAccess->free();

            if (!$hasMarkingPeriodAccess) {
                http_response_code(403);
                exit('Access denied to the selected marking period.');
            }
        }


        // $mp_id = $_REQUEST['mp_id'];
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
            'report_card_csrf_token',
            $reportCardCsrfToken
        )) {

            $requireReportCardCsrf();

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

            $requireReportCardCsrf();

            if ($new_sms) {

            // ------------------------ Start -------------------------- //

                $res = DBGet(DBQueryPrepared(
                    'SELECT *
                    FROM student_gpa_calculated
                    WHERE student_id = ?
                    AND marking_period_id = ?',
                    'ii',
                    [$student_id, $new_sms]
                ));
//	    $rows = mysql_num_rows($res);
            $rows = count($res);

            if ($rows == 0) {
                    DBQueryPrepared(
                        'INSERT INTO student_gpa_calculated
                        (student_id, marking_period_id)
                        VALUES (?, ?)',
                        'ii',
                        [$student_id, $new_sms]
                    );
            } elseif ($rows != 0) {
                echo "<b>"._thisMarkingPeriodsHasBeenUpdated.".</b>";
            }
            // ------------------------- End --------------------------- //
                $mp_id = $new_sms;
            }

            if (!empty($_REQUEST['SMS_GRADE_LEVEL']) && $mp_id) {

                $gradeLevel = $_REQUEST['SMS_GRADE_LEVEL'];

                if (!is_string($gradeLevel) || strlen($gradeLevel) > 3) {
                    http_response_code(400);
                    exit('Invalid grade level.');
                }

                DBQueryPrepared(
                    'UPDATE student_gpa_calculated
                    SET grade_level_short = ?
                    WHERE marking_period_id = ?
                    AND student_id = ?',
                    'sii',
                    [$gradeLevel, $mp_id, $student_id]
                );
            }

            $submittedRows = $_POST['values'] ?? [];

            if (!is_array($submittedRows)) {
                http_response_code(400);
                exit('Invalid grade data.');
            }

            // Only permit fields supported by the selected tab.
            $allowedColumns = $tab_id === 'grades'
                ? [
                    'COURSE_TITLE',
                    'GRADE_PERCENT',
                    'GRADE_LETTER',
                    'UNWEIGHTED_GP',
                    'WEIGHTED_GP',
                    'GP_SCALE'
                ]
                : [
                    'COURSE_TITLE',
                    'CREDIT_ATTEMPTED',
                    'CREDIT_EARNED',
                    'CREDIT_CATEGORY',
                    'GP_SCALE'
                ];

            $gradeQueries = [];

            foreach ($submittedRows as $id => $columns) {

                if (!$mp_id || !is_array($columns)) {
                    http_response_code(400);
                    exit('Invalid grade record.');
                }

                // Reject unauthorized columns and malformed values.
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
                $currentRecord = null;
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

                    // Verify ownership and retrieve the existing GP.
                    $result = DBQueryPrepared(
                        'SELECT IF(
                            ISNULL(UNWEIGHTED_GP),
                            WEIGHTED_GP,
                            UNWEIGHTED_GP
                        ) AS GP
                        FROM student_report_card_grades
                        WHERE ID = ?
                        AND STUDENT_ID = ?
                        AND SCHOOL_ID = ?
                        AND MARKING_PERIOD_ID = ?
                        AND COURSE_PERIOD_ID IS NOT NULL',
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

                // Process editable grade and credit fields.
                foreach ($columns as $column => $value) {

                    if (in_array(
                        $column,
                        ['UNWEIGHTED_GP', 'WEIGHTED_GP', 'GP_SCALE'],
                        true
                    )) {
                        continue;
                    }

                    if ($isNew && trim((string) $value) === '') {
                        continue;
                    }

                    $changes[$column] = $value === '' ? null : $value;
                }

                if ($isNew && empty($changes)) {
                    continue;
                }

                // Preserve weighted/unweighted GP handling.
                if ($tab_id === 'grades') {

                    $gp = $columns['UNWEIGHTED_GP']
                        ?? ($currentRecord['GP'] ?? null);

                    if ($gp === '') {
                        $gp = $currentRecord['GP'] ?? null;
                    }

                    if (($columns['WEIGHTED_GP'] ?? '') === 'Y') {
                        $changes['WEIGHTED_GP'] = $gp;

                        if (!$isNew) {
                            $changes['UNWEIGHTED_GP'] = null;
                        }
                    } else {
                        $changes['UNWEIGHTED_GP'] = $gp;

                        if (!$isNew) {
                            $changes['WEIGHTED_GP'] = null;
                        }
                    }
                }

                if (empty($changes)) {
                    continue;
                }

                if (!$isNew) {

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
                            AND COURSE_PERIOD_ID IS NOT NULL';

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

            // Execute only after all submitted grade records are validated.
            foreach ($gradeQueries as [$sql, $types, $params]) {
                DBQueryPrepared($sql, $types, $params);
        }
        unset($_REQUEST['modfunc']);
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

            // Confirm the grade belongs to the selected student.
            $recordAccess = DBQueryPrepared(
                'SELECT 1
                FROM student_report_card_grades
                WHERE ID = ?
                AND STUDENT_ID = ?
                AND SCHOOL_ID = ?
                AND MARKING_PERIOD_ID = ?
                AND COURSE_PERIOD_ID IS NOT NULL',
                'iiii',
                [$recordId, $student_id, $school_id, $mp_id]
            );

            $authorized = $recordAccess->num_rows > 0;
            $recordAccess->free();

            if (!$authorized) {
                http_response_code(403);
                exit('Access denied to the grade record.');
            }

            // Require POST for confirmed deletion.
            if (
                !empty($_REQUEST['delete_ok']) &&
                (
                    ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
                    empty($_POST['delete_ok'])
                )
            ) {
                http_response_code(405);
                exit('Method not allowed.');
            }

            if (DeletePromptX(
                _studentGrade,
                'delete',
                'report_card_csrf_token',
                $reportCardCsrfToken
            )) {
                $requireReportCardCsrf();

                if (empty($_POST['delete_ok'])) {
                    http_response_code(403);
                    exit('Invalid deletion confirmation.');
                }

                DBQueryPrepared(
                    'DELETE FROM student_report_card_grades
                    WHERE ID = ?
                    AND STUDENT_ID = ?
                    AND SCHOOL_ID = ?
                    AND MARKING_PERIOD_ID = ?
                    AND COURSE_PERIOD_ID IS NOT NULL',
                    'iiii',
                    [$recordId, $student_id, $school_id, $mp_id]
                );
            }
    }
    if (!$_REQUEST['modfunc']) {
        $stuRET = DBGet(DBQuery('SELECT LAST_NAME, FIRST_NAME, MIDDLE_NAME, NAME_SUFFIX from students where STUDENT_ID = ' . $student_id . ''));
        $stuRET = $stuRET[1];
        $displayname = $stuRET['LAST_NAME'] . (($stuRET['NAME_SUFFIX']) ? $stuRET['suffix'] . ' ' : '') . ', ' . $stuRET['FIRST_NAME'] . ' ' . $stuRET['MIDDLE_NAME'];



        $gquery = 'SELECT mp.syear,mp.mp_source, mp.marking_period_id as mp_id, mp.title as mp_name, mp.post_end_date as posted, sg.title as grade_level, 
       sgc.weighted_gpa, sgc.unweighted_gpa
       FROM marking_periods mp, student_gpa_calculated sgc, schools s, school_gradelevels sg, student_enrollment se
       WHERE sgc.marking_period_id = mp.marking_period_id and
        s.id = mp.school_id and sgc.student_id=se.student_id and se.syear=mp.syear and sg.id=se.grade_id and
        mp.mp_source != "History" and sgc.student_id = ' . $student_id . ' AND mp.school_id = \'' . UserSchool() . '\' AND sgc.marking_period_id IN (SELECT marking_period_id FROM student_report_card_grades WHERE student_id = ' . $student_id . ' AND syear = ' . UserSyear() . ' AND course_period_id IS NOT NULL) order by mp.post_end_date';

        $GRET = DBGet(DBQuery($gquery));

        if(is_countable($GRET) && count($GRET) > 1){
        $last_posted = null;
        $gmp = array(); //grade marking_periods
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
            $mp_id = "0";
        }
        $mpselect = "<FORM action=Modules.php?modname=$_REQUEST[modname]&tab_id=" . $_REQUEST['tab_id'] . " method=POST>";
        $mpselect .= "<SELECT class=\"form-control\" name=mp_id onchange='this.form.submit();'>";
        foreach ($gmp as $id => $mparray) {
            $mpselect .= "<OPTION value=" . $id . (($id == $mp_id) ? ' SELECTED' : '') . ">" . $mparray['schoolyear'] . ' ' . $mparray['mp_name'] . ', Grade ' . $mparray['grade_level'] . "</OPTION>";
        }
        // $mpselect .= "<OPTION value=0 " . (($mp_id == '0') ? ' SELECTED' : '') . ">Add another marking period</OPTION>";
        $mpselect .= '</SELECT>';

        $mpselect .= '</FORM>';

        $stu_img_info = [];
        if (UserStudentID()) {
            $stu_img_info = DBGet(DBQuery('SELECT * FROM user_file_upload WHERE USER_ID=' . UserStudentID() . ' AND PROFILE_ID=3 AND SCHOOL_ID=' . UserSchool() . ' AND FILE_INFO=\'stuimg\' AND ID = (SELECT MAX(ID) AS LATEST_UPLOADED_IMG FROM user_file_upload WHERE USER_ID=' . UserStudentID() . ' AND PROFILE_ID=3)'));
        }



        echo '<div class="panel panel-default">';
        DrawHeader(_editReportCardGrades, '<div class="form-group">' . $mpselect . '</div>');

        echo "<FORM class=\"form-horizontal m-b-0\" action=Modules.php?modname=" . strip_tags(trim($_REQUEST[modname])) . "&modfunc=update&tab_id=" . strip_tags(trim($_REQUEST['tab_id'])) . "&mp_id=" . $mp_id . " method=POST>";
            echo '<input type="hidden" name="report_card_csrf_token" value="'
            . htmlspecialchars($reportCardCsrfToken, ENT_QUOTES, 'UTF-8')
            . '">';

        echo '<div class="panel-body alpha-grey">';
        echo '<div class="media">';
        echo '<div class="media-left"><div class="profile-thumb"><img src="' . (count($stu_img_info) > 0 && $stu_img_info[1]['CONTENT'] != '' ? 'data:image/jpeg;base64,' . base64_encode($stu_img_info[1]['CONTENT']) : 'assets/images/placeholder.jpg') . '" class="img-circle" alt=""></div></div>';
        echo '<div class="media-body">';
        echo '<h1 class="no-margin-top">' . $displayname . '</h1>';
        echo '<div class="row">';
        echo '<div class="col-md-4">';
        echo '<div class="row">';
        echo '<label class="control-label col-md-6 text-right">'._weightedGpa.' :</label><label class="control-label col-md-6 text-primary">' . sprintf('%0.2f', $gmp[$mp_id]['weighted_gpa']) . '</label>';
        echo '</div>'; //.row
        echo '</div>'; //.col-md-4
        echo '<div class="col-md-4">';
        echo '<div class="row">';
        echo '<label class="control-label col-md-6 text-right">'._unweightedGpa.' :</label><label class="control-label col-md-6 text-primary">' . sprintf('%0.2f', $gmp[$mp_id]['unweighted_gpa']) . '</label>';
        echo '</div>'; //.row
        echo '</div>'; //.col-md-4

        // $grade_level = DBQuery(DBGet(""));

        $sms_grade_level = TextInput($gmp[$mp_id]['grade_level'], "SMS_GRADE_LEVEL", "", 'size=15 maxlength=3 class=form-control disabled');

        if ($mp_id == "0") {
            $syear = UserSyear();
            $sql = 'SELECT MARKING_PERIOD_ID, SYEAR, TITLE, POST_END_DATE FROM marking_periods WHERE SCHOOL_ID = \'' . UserSchool() .
                    '\' ORDER BY POST_END_DATE';
            $MPRET = DBGet(DBQuery($sql));
            if ($MPRET) {
                $mpoptions = array();
                foreach ($MPRET as $id => $mp) {
                    $mpoptions[$mp['MARKING_PERIOD_ID']] = formatSyear($mp['SYEAR']) . ' ' . $mp['TITLE'];
                }

                //PopTable_grade_header('header');
                echo '<div class="col-md-4">';
                echo '<div class="row">';
                echo '<label class="control-label col-md-5 text-right">'._gradeLevel.'</label>';
                echo '<div class="col-md-7">';
                echo $sms_grade_level;
                echo '</div>'; //.col-md-7
                echo '</div>'; //form-group
                echo '</div>'; //.col-md-4
                echo '</div>'; //.row

                echo '<div class="row">';
                echo '<div class="col-md-6">';
                echo '<div class="form-group">';
                echo '<label class="control-label col-md-4 text-right">'._newMarkingPeriod.' :</label>';
                echo '<div class="col-md-8">';
                echo SelectInput(null, 'new_sms', '', $mpoptions, false, null);
                echo '</div>'; //.col-md-8
                echo '</div>'; //form-group
                echo '</div>'; //.col-md-6
                //PopTable('footer');
            }
        } else {
            echo '<div class="col-md-4">';
            echo '<div class="form-group">';
            echo '<label class="control-label col-md-5 text-right">'._gradeLevel.'</label>';
            echo '<div class="col-md-7">';
            echo $sms_grade_level;
            echo '</div>'; //.col-md-7
            echo '</div>'; //form-group
            echo '</div>'; //.col-md-4
        }

        echo '</div>'; //.row
        echo '</div>'; //.media-body
        echo '</div>'; //.media

        echo '</div>'; //.panel-body.alpha-grey
        echo '<hr class="no-margin" />';


        if ($mp_id != "0") {

            $tabs = array();
            $tabs[] = array('title' =>_grades, 'link' => "Modules.php?modname=$_REQUEST[modname]&tab_id=grades&mp_id=$mp_id");
            $tabs[] = array('title' =>_credits, 'link' => "Modules.php?modname=$_REQUEST[modname]&tab_id=credits&mp_id=$mp_id");
            echo WrapTabs($tabs, "Modules.php?modname=$_REQUEST[modname]&tab_id=$tab_id&mp_id=$mp_id");

            $sql = 'SELECT ID,COURSE_TITLE,GRADE_PERCENT,GRADE_LETTER,
                    IF(ISNULL(UNWEIGHTED_GP),  WEIGHTED_GP,UNWEIGHTED_GP ) AS GP,WEIGHTED_GP as WEIGHTED_GP,
                    GP_SCALE,CREDIT_ATTEMPTED,CREDIT_EARNED,CREDIT_CATEGORY, COURSE_PERIOD_ID
                       FROM student_report_card_grades WHERE STUDENT_ID = ' . $student_id . ' AND COURSE_PERIOD_ID IS NOT NULL AND MARKING_PERIOD_ID = ' . $mp_id . ' ORDER BY ID';

                    //    echo $sql;


            //build forms based on tab selected
            if ($_REQUEST['tab_id'] == 'grades' || $_REQUEST['tab_id'] == '') {
                $functions = array('COURSE_TITLE' => 'makeTextInput',
                    'GRADE_PERCENT' => 'makeTextInput',
                    'GRADE_LETTER' => 'makeLetterGrade',
                    'GP' => 'makeTextInput',
                    'WEIGHTED_GP' => 'makeCheckboxInput',
                    'GP_SCALE' => 'makeTextInput',
                );
                $LO_columns = array('COURSE_TITLE' =>str_replace(':', '', _courseName),
                    'GRADE_PERCENT' =>_percentage,
                    'GRADE_LETTER' =>_letterGrade,
                    'GP' =>_gpValue,
                    'WEIGHTED_GP' =>_weightedGp,
                    'GP_SCALE' =>_gradeScale,
                );
                // $link['add']['html'] = array('COURSE_TITLE' => makeTextInput('', 'COURSE_TITLE'),
                //     'GRADE_PERCENT' => makeTextInput('', 'GRADE_PERCENT'),
                //     'GRADE_LETTER' => makeTextInput('', 'GRADE_LETTER'),
                //     'GP' => makeTextInput('', 'GP'),
                //     'WEIGHTED_GP' => makeCheckboxInput('', 'WEIGHTED_GP'),
                //     'GP_SCALE' => makeTextInput('', 'GP_SCALE'),
                // );
            } else {
                $functions = array('COURSE_TITLE' => 'makeTextInput',
                    'CREDIT_ATTEMPTED' => 'makeTextInput',
                    'CREDIT_EARNED' => 'makeTextInput',
                    'CREDIT_CATEGORY' => 'makeTextInput'
                );
                $LO_columns = array('COURSE_TITLE' =>str_replace(':', '', _courseName),
                    'CREDIT_ATTEMPTED' =>_creditAttempted,
                    'CREDIT_EARNED' =>_creditEarned,
                    'CREDIT_CATEGORY' =>_creditCategory,
                );
                // $link['add']['html'] = array('COURSE_TITLE' => makeTextInput('', 'COURSE_TITLE'),
                //     'CREDIT_ATTEMPTED' => makeTextInput('', 'CREDIT_ATTEMPTED'),
                //     'CREDIT_EARNED' => makeTextInput('', 'CREDIT_EARNED'),
                //     'CREDIT_CATEGORY' => makeTextInput('', 'CREDIT_CATEGORY')
                // );
            }
            $link['remove']['link'] = "Modules.php?modname=$_REQUEST[modname]&modfunc=remove&mp_id=$mp_id";
            $link['remove']['variables'] = array('id' => 'ID');
            // $link['add']['html']['remove'] = button('add');
            $LO_ret = DBGet(DBQuery($sql), $functions);
            $singular = _course;
            $plural = _courses;

            //PopTable_wo_header('header');

            ListOutputWithStudentInfo($LO_ret, $LO_columns, $singular, $plural, $link, array(), array('count' =>true, 'download' =>true, 'search' =>true));
            //PopTable('footer');
        }


        echo '<div class="panel-footer text-right p-r-20">';
        // if (!$LO_ret) {
        //     echo SubmitButton(_removeMarkingPeriod, 'removemp', 'class="btn btn-primary"');
        //     echo '&nbsp;';
        // }
        echo SubmitButton(_save, '', 'class="btn btn-primary" onclick="self_disable(this);"');

        echo '</div>';

        echo '</div>'; //.panel
        echo '</FORM>';
    }else{
        echo '<div class="panel panel-default">';
        echo '<div class="panel-body">';
        echo '<div class="alert alert-danger  m-b-0">'._noRecordsWereFound.'</div>';
        echo '</div>';
        echo '</div>';

        echo '</div>'; //.panel
    }

}
    }
} catch (RuntimeException $e) {
    http_response_code(500);
    exit('Unable to process report card grades.');
}

function makeTextInput($value, $name) {
    global $THIS_RET;

    if ($THIS_RET['ID'])
        $id = $THIS_RET['ID'];
    else
        $id = 'new';
    if ($name == 'COURSE_TITLE')
        $extra = 'size=25 maxlength=25 class=form-control';
    elseif ($name == 'GRADE_PERCENT')
        $extra = 'size=6 maxlength=6 class=form-control';
    elseif ($name == 'GRADE_LETTER')
        $extra = 'size=5 maxlength=5 class=form-control';
    elseif ($name == 'GP') {
        $name = 'UNWEIGHTED_GP';
        $extra = 'size=5 maxlength=5 class=form-control';
    } elseif ($name = 'GP_SCALE'){
        $extra = 'size=10 maxlength=10 class=form-control disabled';
    } else {
        $extra = 'size=10 maxlength=10 class=form-control';
    }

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
    else
        $no = 'No';

    return '<input type=hidden name=values[' . $id . '][' . $name . '] value="' . $value . '" />' . CheckboxInput($value, 'values[' . $id . '][' . $name . ']', '', '', ($id == 'new' ? true : false), $yes, $no, false);
}

function makeLetterGrade($value, $name) {
    global $THIS_RET;

    $grade_letters_RET = DBGet(DBQuery("SELECT TITLE FROM report_card_grades WHERE grade_scale_id = (SELECT grade_scale_id FROM course_periods WHERE course_period_id = '$THIS_RET[COURSE_PERIOD_ID]')"));
    $grade_letter_select = array();
    foreach ($grade_letters_RET as $id => $grade_letter) {
        $grade_letter_select += array($grade_letter['TITLE'] => $grade_letter['TITLE']);
    }

    if ($THIS_RET['ID'])
        $id = $THIS_RET['ID'];
    else
        $id = 'new';

    return SelectInput($value, "values[$id][$name]", '', $grade_letter_select, false);
}

?>
