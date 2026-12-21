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
DrawBC(""._gradebook." > ".ProgramTitle());
echo '<div id="calculating" style="display: none; padding-top:20px; padding-bottom:15px;"><img src="assets/missing_attn_loader.gif" /><br/><br/><br/><span style="color:#c90000;"><span style=" font-size:15px; font-weight:bold;">'._pleaseWait.'.</span><br /><span style=" font-size:12px;">'._pleaseWait.'</span></span></div>
<div id="resp" style="font-size:14px"></div>';
$mps = GetAllMP(GetMPTable(GetMP(UserMP(),'TABLE')),  UserMP());
$mps = explode(',',str_replace("'",'',$mps));
$message = '<TABLE><TR><TD colspan=7 align=center>';
foreach($mps as $mp)
{
	if($mp && $mp!='0')
		$message .= '<INPUT type=radio name=marking_period_id value='.$mp.($mp==UserMP()?' CHECKED':'').'>'.GetMP($mp).'<BR>';
}
$message .= '</TD></TR></TABLE>';
// Generate a session-based CSRF token for GPA recalculation.
if (
    empty($_SESSION['gpa_recalc_csrf_token']) ||
    !is_string($_SESSION['gpa_recalc_csrf_token'])
) {
    $_SESSION['gpa_recalc_csrf_token'] = bin2hex(random_bytes(32));
}

if (($_REQUEST['search_modfunc'] ?? '') === 'list') {

    echo '<form name="sav" id="sav"
        action="Modules.php?modname=grades/FixGPA.php&amp;modfunc=save"
        method="POST">';

    echo '<input type="hidden" name="gpa_recalc_csrf_token" value="'
        . htmlspecialchars(
            $_SESSION['gpa_recalc_csrf_token'],
            ENT_QUOTES,
            'UTF-8'
        )
        . '">';

    PopTable_wo_header('header');

    echo '<CENTER><h4>'
        . _whenDoYouWantToRecalculateTheRunningGpaNumbers
        . '</h4></CENTER><br/>';

    echo '<center>' . $message . '</center>';

    PopTable('footer');
}

if (clean_param($_REQUEST['modfunc'] ?? '', PARAM_ALPHA) === 'save') {

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }

    $csrfToken = $_POST['gpa_recalc_csrf_token'] ?? null;

    if (
        !is_string($csrfToken) ||
        !hash_equals(
            $_SESSION['gpa_recalc_csrf_token'],
            $csrfToken
        )
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $selectedStudents = $_POST['student'] ?? [];

    if (!is_array($selectedStudents)) {
        http_response_code(400);
        exit('Invalid student selection.');
    }

    if (!empty($selectedStudents)) {

        $studentIds = [];

        $options = [
            'options' => [
                'min_range' => 1,
                'max_range' => 2147483647
            ]
        ];

        foreach (array_keys($selectedStudents) as $studentId) {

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

        $mp = filter_var(
            $_POST['marking_period_id'] ?? null,
            FILTER_VALIDATE_INT,
            $options
        );

        if ($mp === false) {
            http_response_code(400);
            exit('Invalid marking period.');
        }

        $stu_all = implode(',', array_unique($studentIds));

        echo '<script type="text/javascript">recalculate_gpa('
            . json_encode($stu_all)
            . ','
            . json_encode((string) $mp)
            . ','
            . json_encode($csrfToken)
            . ');</script>';

    } else {

        $err = '<b><font color="red">'
            . _noStudentsAreSelected
            . '.</font></b>';

        unset($_REQUEST['modfunc']);
    }
}

echo $err ?? '';
if(!$_REQUEST['modfunc'])
{
	$extra['link'] = array('FULL_NAME'=>false);
	$extra['SELECT'] = ",Concat(NULL) AS CHECKBOX ";
	$extra['functions'] = array('CHECKBOX'=>'_makeChooseCheckbox');
	$extra['columns_before'] = array('CHECKBOX'=>'</A><INPUT type=checkbox value=Y name=controller onclick="checkAll(this.form,this.form.controller.checked,\'student\');"><A>');
	$extra['new'] = true;
        $extra['GROUP']="STUDENT_ID";
        
        Search('student_id',$extra);
	if($_REQUEST['search_modfunc']=='list')
	{
            if($_SESSION['count_stu']!=0)
		echo '<BR><CENTER>'.SubmitButton(_recalculateGpa,'','class=btn_re_enroll').'</CENTER>';
		echo "</FORM>";
	}

}

function _makeChooseCheckbox()
{	global $THIS_RET;

		return "<INPUT type=checkbox name=student[".$THIS_RET['STUDENT_ID']."] value=Y>";
}
?>