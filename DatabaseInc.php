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
// Establish MySQL DB connection.
include 'RedirectRootInc.php';
include 'ConnectionClass.php';
require_once "functions/PragRepFnc.php";
function db_start()
{
    global $DatabaseServer, $DatabaseUsername, $DatabasePassword, $DatabaseName, $DatabasePort, $DatabaseType, $connection;
    $connection = new ConnectDBOpensis();
    switch ($DatabaseType) {
        case 'mysqli':

            if ($connection->auto_init == true) {
                $connection = $connection->init($DatabaseServer, $DatabaseUsername, $DatabasePassword, $DatabaseName, $DatabasePort);
if ($connection instanceof mysqli && !$connection->connect_errno) {
                mysqli_set_charset($connection, "utf8");
            }
            }
            break;
    }

    // Error code for both.
    if (!($connection instanceof mysqli) || $connection->connect_errno) {
        switch ($DatabaseType) {
            case 'mysqli':
                $errormessage = $connection instanceof mysqli ? $connection->connect_error : 'Unable to initialize mysqli connection.';
                break;
        }
        $serverLabel = $DatabaseServer . (!empty($DatabasePort) ? ':' . $DatabasePort : '');
        db_show_error("", "" . _couldNotConnectToDatabase . ": $serverLabel", $errormessage);
    }
    return $connection;
}


##### Connection help #####
if (!empty($DatabaseServer) && !empty($DatabaseUsername) && !empty($DatabaseName)) {
    if (!empty($DatabasePort)) {
        $connection = mysqli_connect($DatabaseServer, $DatabaseUsername, $DatabasePassword, $DatabaseName, (int) $DatabasePort);
    } else {
    $connection = mysqli_connect($DatabaseServer, $DatabaseUsername, $DatabasePassword, $DatabaseName);
    }

    if ($connection) {
        $result = $connection->query("SHOW VARIABLES WHERE VARIABLE_NAME = 'event_scheduler'");
            if ($result && mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
            if (!empty($row['Value']) && strtolower($row['Value']) !== 'on') {
                $connection->query("SET GLOBAL event_scheduler = ON");
                }
            }
        $result = mysqli_query($connection, "SELECT @@GLOBAL.sql_mode AS sql_mode");
            if ($result && mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
            if (!empty($row['sql_mode']) && strtoupper($row['sql_mode']) !== 'NO_ENGINE_SUBSTITUTION') {
                $connection->query("SET @@GLOBAL.sql_mode = 'NO_ENGINE_SUBSTITUTION'");
                }
            }
        $result = mysqli_query($connection, "SELECT @@GLOBAL.log_bin_trust_function_creators AS lbtfc");
            if ($result && mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
            if ((int) $row['lbtfc'] !== 1) {
                $connection->query("SET @@GLOBAL.log_bin_trust_function_creators = 1");
                }
            }
        }   
    }

# ---------- #
#  Debugger  #
# ---------- #
// if (!$connection)
// {
// 	die('Could Not Connect: ' . mysqli_error($connection) . mysqli_errno($connection));
// }

// // Do Database Stuff Here
// mysqli_close($connection);


// This function connects, and does the passed query, then returns a connection identifier.
// Not receiving the return == unusable search.
//        ie, $processable_results = DBQuery("select * from students");
function DBQuery($sql)
{
    global $DatabaseType, $_openSIS, $connection;

    // $connection = db_start();

    if (!empty($_SESSION['STAFF_ID'])) {
        $userId = $_SESSION['STAFF_ID'];
    } elseif (!empty($_SESSION['STUDENT_ID'])) {
        $userId = $_SESSION['STUDENT_ID'];
    } else {
        $userId = '';
    }
    if (!empty($userId))
        $connection->query("set @userId= $userId;");
    switch ($DatabaseType) {
        case 'mysqli':

            $sql = str_replace('&amp;', "", $sql);
            $sql = str_replace('&quot', "", $sql);
            $sql = str_replace('&#039;', "", $sql);
            $sql = str_replace('&lt;', "", $sql);
            $sql = str_replace('&gt;', "", $sql);
            $sql = par_rep("/([,\(=])[\r\n\t ]*''/", '\\1NULL', $sql);
            if (preg_match_all("/'(\d\d-[A-Za-z]{3}-\d{2,4})'/", $sql, $matches)) {
                foreach ($matches[1] as $match) {
                    $date_cheker_mod = explode('-', $match);
                    if (strlen($date_cheker_mod[2]) == 4 && $date_cheker_mod[2] < 1970) {
                        $month_names = array('JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04', 'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AUG' => '08', 'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DEC' => '12');
                        $date_cheker_mod[1] = $month_names[$date_cheker_mod[1]];
                        $dt = $date_cheker_mod[2] . '-' . $date_cheker_mod[1] . '-' . $date_cheker_mod[0];
                    } else {
                        $dt = date('Y-m-d', strtotime($match));
                    }

                    $sql = par_rep("/'$match'/", "'$dt'", $sql);
                }
            }
            if (substr($sql, 0, 6) == "BEGIN;") {
                $array = explode(";", $sql);

                foreach ($array as $value) {
                    if ($value != "") {
                        $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                        if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                            $result = $connection->query($value);
                        }
                        if (!$result) {
                            $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                            if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                                $connection->query("ROLLBACK");
                                die(db_show_error($sql, _dbExecuteFailed, mysqli_error($connection)));
                            }
                        }
                    }
                }
            } else {
                $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                    try {
                        $result = $connection->query($sql);
                    } catch (Exception $e) {
                        die(db_show_error($sql, _dbExecuteFailed, mysqli_error($connection)));
                    }
                }
            }
            break;
    }
    return $result ?? false;
}



/**
 * Execute a parameterized MySQLi query.
 *
 * Returns mysqli_result for SELECT queries and
 * true for successful INSERT, UPDATE or DELETE queries.
 * Throws RuntimeException on execution failure.
 */
function DBQueryPrepared($sql, $types = '', array $params = [])
{
    global $DatabaseType, $connection;

    $stmt = null;
    $params = array_values($params);

    try {
        if (
            $DatabaseType !== 'mysqli' ||
            !($connection instanceof mysqli)
        ) {
            throw new RuntimeException('Invalid database connection.');
        }

        if (
            !is_string($types) ||
            preg_match('/[^isd]/', $types) ||
            strlen($types) !== count($params)
        ) {
            throw new RuntimeException('Invalid query parameters.');
        }

        // Preserve existing openSIS database audit context.
        $userId = $_SESSION['STAFF_ID']
            ?? $_SESSION['STUDENT_ID']
            ?? null;

        if (!empty($userId)) {
            $userId = filter_var(
                $userId,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($userId === false) {
                throw new RuntimeException('Invalid audit user.');
            }

            if (!$connection->query('SET @userId = ' . $userId)) {
                throw new RuntimeException('Audit context failed.');
            }
        } else {
            if (!$connection->query('SET @userId = NULL')) {
                throw new RuntimeException('Audit context failed.');
            }
        }

        // Prepare the SQL statement.
        $stmt = $connection->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException('Statement preparation failed.');
        }

        if ($stmt->param_count !== count($params)) {
            throw new RuntimeException('Parameter count mismatch.');
        }

        // Bind parameters when required.
        if ($types !== '') {
            if (!$stmt->bind_param($types, ...$params)) {
                throw new RuntimeException('Parameter binding failed.');
            }
        }

        // Execute the SQL statement.
        if (!$stmt->execute()) {
            throw new RuntimeException('Statement execution failed.');
        }

        // Return result set for SELECT queries.
        if ($stmt->field_count > 0) {
            $result = $stmt->get_result();

            if ($result === false) {
                throw new RuntimeException('Result retrieval failed.');
            }

            return $result;
        }

        return true;

    } catch (Throwable $e) {
        error_log(
            'DBQueryPrepared failed. Error code: ' . $e->getCode()
        );

        throw new RuntimeException('Database execution failed.');

    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}














function DBQuery_assignment($sql)
{
    global $DatabaseType, $_openSIS, $connection;

    $connection = db_start();

    switch ($DatabaseType) {
        case 'mysqli':
            $sql = par_rep("/([,\(=])[\r\n\t ]*''/", '\\1NULL', $sql);
            if (preg_match_all("/'(\d\d-[A-Za-z]{3}-\d{2,4})'/", $sql, $matches)) {
                foreach ($matches[1] as $match) {
                    $date_cheker_mod = explode('-', $match);
                    if (strlen($date_cheker_mod[2]) == 4 && $date_cheker_mod[2] < 1970) {
                        $month_names = array('JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04', 'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AUG' => '08', 'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DEC' => '12');
                        $date_cheker_mod[1] = $month_names[$date_cheker_mod[1]];
                        $dt = $date_cheker_mod[2] . '-' . $date_cheker_mod[1] . '-' . $date_cheker_mod[0];
                    } else {
                        $dt = date('Y-m-d', strtotime($match));
                    }

                    $sql = par_rep("/'$match'/", "'$dt'", $sql);
                }
            }
            if (substr($sql, 0, 6) == "BEGIN;") {
                $array = explode(";", $sql);
                foreach ($array as $value) {
                    if ($value != "") {
                        $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                        if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                            $result = $connection->query($value);
                        }
                        if (!$result) {
                            $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                            if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                                $connection->query("ROLLBACK");
                                die(db_show_error($sql, _dbExecuteFailed, mysqli_error($connection)));
                            }
                        }
                    }
                }
            } else {
                $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                    $result = $connection->query($sql) or die(db_show_error($sql, _dbExecuteFailed, mysqli_error($connection)));
                }
            }
            break;
    }
    return $result ?? false;
}
function DBQueryMod($sql)
{
    global $DatabaseType, $_openSIS, $connection;

    $connection = db_start();

    switch ($DatabaseType) {
        case 'mysqli':
            $sql = str_replace('&amp;', "", $sql);
            $sql = str_replace('&quot', "", $sql);
            $sql = str_replace('&#039;', "", $sql);
            $sql = str_replace('&lt;', "", $sql);
            $sql = str_replace('&gt;', "", $sql);

            if (preg_match_all("/'(\d\d-[A-Za-z]{3}-\d{2,4})'/", $sql, $matches)) {
                foreach ($matches[1] as $match) {
                    $dt = date('Y-m-d', strtotime($match));
                    $sql = par_rep("/'$match'/", "'$dt'", $sql);
                }
            }
            if (substr($sql, 0, 6) == "BEGIN;") {
                $array = explode(";", $sql);
                foreach ($array as $value) {
                    if ($value != "") {
                        $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                        if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                            $result = $connection->query($value);
                        }

                        if (!$result) {
                            $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                            if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                                $connection->query("ROLLBACK");
                                die(db_show_error($sql, _dbExecuteFailed, mysqli_error($connection)));
                            }
                        }
                    }
                }
            } else {
                $user_agent = explode('/', $_SERVER['HTTP_USER_AGENT'] ?? '');
                if (isset($user_agent[0]) && $user_agent[0] === 'Mozilla') {
                    $result = $connection->query($sql) or die(db_show_error($sql, _dbExecuteFailed, mysqli_error($connection)));
                }
            }
            break;
    }
    return $result ?? false;
}

// return next row.
function db_fetch_row($result)
{
    global $DatabaseType;
    $return = null;

    switch ($DatabaseType) {
        case 'mysqli':
            if ($result instanceof mysqli_result) {
            $return = $result->fetch_assoc();
            if (is_array($return)) {
                    foreach ($return as $key => $value) {
                    if (is_int($key)) {
                        unset($return[$key]);
                    }
                }
            }
            }
            break;
    }
    return is_array($return) ? array_change_key_case($return, CASE_UPPER) : $return;
}

// returns code to go into SQL statement for accessing the next value of a sequence function db_seq_nextval($seqname)
function db_seq_nextval($seqname)
{
    global $DatabaseType;

    if ($DatabaseType == 'mysqli') {
        $seq = "fn_" . strtolower($seqname) . "()";
    }

    return $seq;
}

// DECODE and CASE-WHEN support

function db_case($array)
{
    global $DatabaseType;

    $counter = 0;
    if ($DatabaseType == 'mysqli') {
        $array_count = count($array);
        $string = " CASE WHEN $array[0] =";
        $counter++;
        $arr_count = count($array);
        for ($i = 1; $i < $arr_count; $i++) {
            $value = $array[$i];

            if ($value == "''" && substr($string, -1) == '=') {
                $value = ' IS NULL';
                $string = substr($string, 0, -1);
            }

            $string .= "$value";
            if ($counter == ($array_count - 2) && $array_count % 2 == 0) {
                $string .= " ELSE ";
            } elseif ($counter == ($array_count - 1)) {
                $string .= " END ";
            } elseif ($counter % 2 == 0) {
                $string .= " WHEN $array[0]=";
            } elseif ($counter % 2 == 1) {
                $string .= " THEN ";
            }

            $counter++;
        }
    }

    return $string;
}

function db_properties($table)
{
    global $DatabaseType, $DatabaseUsername;

    switch ($DatabaseType) {
        case 'mysqli':
            $result = DBQuery("SHOW COLUMNS FROM $table");
            while ($row = db_fetch_row($result)) {
                //$properties[strtoupper($row['FIELD'])]['TYPE'] = strtoupper($row['TYPE'], strpos($row['TYPE'], '('));
                $properties[strtoupper($row['FIELD'])]['TYPE'] = strpos(strtoupper($row['TYPE']), '(');
                if (!$pos = strpos($row['TYPE'], ',')) {
                    $pos = strpos($row['TYPE'], ')');
                } else {
                    $properties[strtoupper($row['FIELD'])]['SCALE'] = substr($row['TYPE'], $pos + 1);
                }

                $properties[strtoupper($row['FIELD'])]['SIZE'] = substr($row['TYPE'], strpos($row['TYPE'], '(') + 1, $pos);

                if ($row['NULL'] != '') {
                    $properties[strtoupper($row['FIELD'])]['NULL'] = "Y";
                } else {
                    $properties[strtoupper($row['FIELD'])]['NULL'] = "N";
                }
            }
            break;
    }
    return $properties;
}

function db_show_error($sql, $failnote, $additional = '')
{
    global $openSISTitle, $openSISVersion, $openSISNotifyAddress;

    // PopTable('header', _error);
    $labels = array(
        'error' => defined('_error') ? _error : 'Error',
        'date' => defined('_date') ? _date : 'Date',
        'failureNotice' => defined('_failureNotice') ? _failureNotice : 'Failure Notice',
        'sql' => defined('_sql') ? _sql : 'SQL',
        'traceback' => defined('_traceback') ? _traceback : 'Traceback',
        'additionalInformation' => defined('_additionalInformation') ? _additionalInformation : 'Additional Information',
        'summary' => defined('_openSisHasEncounteredAnErrorThatCouldHaveResultedFromAnyOfTheFollowing')
            ? _openSisHasEncounteredAnErrorThatCouldHaveResultedFromAnyOfTheFollowing
            : 'openSIS encountered an error that may have been caused by one of the following',
        'invalidDataInput' => defined('_invalidDataInput') ? _invalidDataInput : 'Invalid data input',
        'databaseSqlError' => defined('_databaseSqlError') ? _databaseSqlError : 'Database SQL error',
        'programError' => defined('_programError') ? _programError : 'Program error',
        'screenshotHelp' => defined('_pleaseTakeThisScreenShotAndSendItToYourOpenSisRepresentativeForDebuggingAndResolution')
            ? _pleaseTakeThisScreenShotAndSendItToYourOpenSisRepresentativeForDebuggingAndResolution
            : 'Please take a screenshot and send it to your openSIS representative for debugging and resolution',
        'sqlStatement' => defined('_sqlStatement') ? _sqlStatement : 'SQL Statement',
        'additionalInfo' => defined('_additionalInfo') ? _additionalInfo : 'Additional Info',
        'requestArray' => defined('_requestArray') ? _requestArray : 'Request Array',
        'sessionArray' => defined('_sessionArray') ? _sessionArray : 'Session Array',
        'dbErrorMailSubject' => defined('_openSisDatabaseError') ? _openSisDatabaseError : 'openSIS Database Error',
    );

    if (function_exists('PopTable')) {
        PopTable('header', $labels['error']);
    } else {
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . htmlspecialchars($labels['error']) . '</title></head><body style="font-family: Arial, sans-serif; margin: 20px;">';
        echo '<h2>' . htmlspecialchars($labels['error']) . '</h2>';
    }

    $tb = debug_backtrace();
    // $error = $tb[1]['file'] . " at " . $tb[1]['line'];
    $error = ($tb[1]['file'] ?? 'unknown file') . " at " . ($tb[1]['line'] ?? 'unknown line');
    echo "
		<TABLE CELLSPACING=10 BORDER=0>
			<TD align=right><b>" . $labels['date'] . ":</b></TD>
			<TD><pre>" . date("m/d/Y h:i:s") . "</pre></TD>
		</TR><TR>
			<TD align=right><b>" . $labels['failureNotice'] . ":</b></TD>
			<TD><pre> $failnote </pre></TD>
		</TR><TR>
			<TD align=right><b>" . $labels['sql'] . ":</b></TD>
			<TD>$sql</TD>
		</TR>
		</TR><TR>
			<TD align=right><b>" . $labels['traceback'] . ":</b></TD>
			<TD>$error</TD>
		</TR>
		</TR><TR>
			<TD align=right><b>" . $labels['additionalInformation'] . ":</b></TD>
			<TD>$additional</TD>
		</TR>
		</TABLE>";
    echo "
		<TABLE CELLSPACING=10 BORDER=0>
			<TR><TD align=right><b>" . $labels['date'] . ":</TD>
			<TD><pre>" . date("m/d/Y h:i:s") . "</pre></TD>
		</TR><TR>
			<TD align=right></TD>
			<TD>" . $labels['summary'] . ":
			<br/>
			<ul>
			<li>" . $labels['invalidDataInput'] . "</li>
			<li>" . $labels['databaseSqlError'] . "</li>
			<li>" . $labels['programError'] . "</li>
			</ul>

			" . $labels['screenshotHelp'] . ".
			</TD>
		</TR>

		</TABLE>";
    //Something you have asked the system to do has thrown a database error.  A system administrator has been notified, and the problem will be fixed as soon as possible.  It might be that changing the input parameters sent to this program will cause it to run properly.  Thanks for your patience.
    if (function_exists('PopTable')) {
    PopTable('footer');
    } else {
        echo '</body></html>';
    }
    echo "<!-- " . $labels['sqlStatement'] . ": \n\n $sql \n\n -->";

    if ($openSISNotifyAddress) {
        $message = "System : " . $openSISTitle . " \n";
        $message .= "" . $labels['date'] . ": " . date("m/d/Y h:i:s") . "\n";
        $message .= " Page : " . $_SERVER['PHP_SELF'] . ' ' . ProgramTitle() . " \n\n";
        $message .= "" . $labels['failureNotice'] . ":  $failnote \n";
        $message .= "" . $labels['additionalInfo'] . ": $additional \n";
        $message .= "\n $sql \n";
        $message .= "" . $labels['requestArray'] . ": \n" . ShowVar($_REQUEST, 'Y', 'N');
        $message .= "\n\n" . $labels['sessionArray'] . ": \n" . ShowVar($_SESSION, 'Y', 'N');
        mail($openSISNotifyAddress, $labels['dbErrorMailSubject'], $message);
    }

    die();
}
