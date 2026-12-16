<?php
declare(strict_types=1);
namespace App\Integrations\Moodle;

use RuntimeException;

/** Cliente Moodle REST: sin operaciones de escritura en v0.11.0. */
final class MoodleRestClient
{
    private string $endpoint;
    private string $token;
    private int $timeout;

    public function __construct(array $env)
    {
        if (!filter_var($env['MOODLE_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('La integración Moodle está deshabilitada (MOODLE_ENABLED).');
        }
        $base = trim((string)($env['MOODLE_BASE_URL'] ?? ''));
        $token = trim((string)($env['MOODLE_TOKEN'] ?? ''));
        if ($base === '' || $token === '') {
            throw new RuntimeException('Faltan MOODLE_BASE_URL o MOODLE_TOKEN en .env.');
        }
        $parts = parse_url($base);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('MOODLE_BASE_URL debe ser una URL HTTPS válida sin credenciales ni parámetros.');
        }
        $this->endpoint = rtrim($base, '/') . '/webservice/rest/server.php';
        $this->token = $token;
        $this->timeout = max(3, min(60, (int)($env['MOODLE_TIMEOUT'] ?? 30)));
    }

    public function siteInfo(): array
    {
        return $this->read('core_webservice_get_site_info');
    }

    public function categories(): array
    {
        return $this->read('core_course_get_categories');
    }

    public function courses(): array
    {
        return $this->read('core_course_get_courses');
    }

    /** Grupos del curso, lectura exclusiva por REST. */
    public function courseGroups(int $courseId): array
    {
        if ($courseId < 1) throw new RuntimeException('ID de curso inválido.');
        return $this->call('core_group_get_course_groups', ['courseid' => $courseId]);
    }

    /** Participantes del curso: consulta de solo lectura, requiere core_enrol_get_enrolled_users. */
    public function enrolledUsers(int $courseId): array
    {
        if ($courseId < 1) throw new RuntimeException('ID de curso inválido.');
        return $this->call('core_enrol_get_enrolled_users', ['courseid'=>$courseId]);
    }

    /** Consulta exacta de cuentas Moodle. No crea ni actualiza usuarios. */
    public function usersByField(string $field, array $values): array
    {
        if (!in_array($field, ['username', 'email'], true)) {
            throw new RuntimeException('Campo de búsqueda Moodle no permitido.');
        }
        $values = array_values(array_unique(array_filter(array_map('trim', $values), static fn(string $v): bool => $v !== '')));
        if (!$values) return [];
        if (count($values) > 100) throw new RuntimeException('Demasiados usuarios en una consulta.');
        return $this->call('core_user_get_users_by_field', ['field' => $field, 'values' => $values]);
    }

    /** Búsqueda por criterio mediante API oficial. Solo lectura; filtrar coincidencia exacta en Orion. */
    public function searchUsers(string $field, string $value): array
    {
        if (!in_array($field, ['username', 'email'], true)) {
            throw new RuntimeException('Criterio Moodle no permitido.');
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > 254) return [];
        $response = $this->call('core_user_get_users', [
            'criteria' => [['key' => $field, 'value' => $value]],
        ]);
        if (!isset($response['users']) || !is_array($response['users'])) {
            throw new RuntimeException('Respuesta inesperada de core_user_get_users.');
        }
        return $response['users'];
    }

    /** Búsqueda exacta institucional mediante plugin Orion. Solo lectura. */
    public function institutionalIdentity(string $field, string $value): array
    {
        if (!in_array($field, ['username', 'email'], true)) {
            throw new RuntimeException('Campo de identidad no permitido.');
        }
        $response = $this->call('local_oriontemplate_find_identity', [
            'field' => $field, 'value' => trim($value),
        ]);
        if (!isset($response['users']) || !is_array($response['users'])) {
            throw new RuntimeException('Respuesta inesperada de consulta institucional.');
        }
        return $response['users'];
    }

    /** Crea un grupo en un curso validado; la confirmación se controla en el servidor Orion. */
    public function createGroup(int $courseId, string $name): array
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Sincronización Moodle deshabilitada.');
        }
        if ($courseId < 1 || trim($name) === '' || mb_strlen($name) > 254) {
            throw new RuntimeException('Datos de grupo inválidos.');
        }
        $result = $this->call('core_group_create_groups', ['groups' => [[
            'courseid' => $courseId,
            'name' => trim($name),
            'description' => '',
            'descriptionformat' => 1,
        ]]]);
        if (!isset($result[0]['id']) || (int)$result[0]['id'] < 1) {
            throw new RuntimeException('Moodle no confirmó el ID del grupo.');
        }
        return $result[0];
    }

    /** Escritura explícita: la sincronización debe estar habilitada por configuración. */
    public function createCategory(string $name, int $parentId, string $idnumber): array
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Sincronización Moodle deshabilitada en .env.');
        }
        if ($parentId < 1 || trim($name) === '') {
            throw new RuntimeException('Nombre o categoría padre inválidos.');
        }
        $result = $this->call('core_course_create_categories', [
            'categories' => [[
                'name' => $name, 'parent' => $parentId, 'idnumber' => $idnumber,
            ]],
        ]);
        if (!isset($result[0]['id']) || (int)$result[0]['id'] < 1) {
            throw new RuntimeException('Moodle no confirmó el ID de la categoría creada.');
        }
        return $result[0];
    }

    /** Crea un curso vacío bajo una categoría validada. Nunca inscribe usuarios. */
    public function createCourse(string $name, string $shortname, string $idnumber, int $categoryId, int $startDate, int $endDate): array
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Sincronización Moodle deshabilitada.');
        }
        if ($categoryId < 1 || trim($name) === '' || trim($shortname) === '' || trim($idnumber) === '') {
            throw new RuntimeException('Datos de curso incompletos.');
        }
        $course = ['fullname'=>$name, 'shortname'=>$shortname, 'idnumber'=>$idnumber,
            'categoryid'=>$categoryId, 'format'=>'topics', 'visible'=>0,
            'startdate'=>$startDate > 0 ? $startDate : time()];
        if ($endDate > $startDate && $startDate > 0) $course['enddate'] = $endDate;
        $result = $this->call('core_course_create_courses', ['courses'=>[$course]]);
        if (!isset($result[0]['id']) || (int)$result[0]['id'] < 1) {
            throw new RuntimeException('Moodle no confirmó el ID del curso creado.');
        }
        return $result[0];
    }

    /** Servicio local/oriontemplate instalado en Moodle: nunca escribe sin habilitación explícita. */
    public function templateSections(int $courseId): array
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) throw new RuntimeException('Sincronización Moodle deshabilitada.');
        if ($courseId < 1) throw new RuntimeException('Curso inválido.');
        return $this->call('local_oriontemplate_apply_sections', ['courseid' => $courseId]);
    }

    public function templateActivity(int $courseId, int $section, string $type, string $name, string $url = ''): array
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) throw new RuntimeException('Sincronización Moodle deshabilitada.');
        if ($courseId < 1 || $section < 1 || trim($name) === '') throw new RuntimeException('Datos de actividad inválidos.');
        return $this->call('local_oriontemplate_add_activity', [
            'courseid' => $courseId, 'sectionnum' => $section,
            'type' => $type, 'name' => $name, 'url' => $url,
        ]);
    }

    /** Consulta actividades del curso sin modificar Moodle. */
    public function courseContents(int $courseId): array
    {
        if ($courseId < 1) throw new RuntimeException('ID de curso inválido.');
        return $this->call('core_course_get_contents', ['courseid'=>$courseId]);
    }

    /** Consulta el libro de calificaciones de un único estudiante. */
    public function userGradeItems(int $courseId, int $userId): array
    {
        if ($courseId < 1 || $userId < 1) throw new RuntimeException('Curso o usuario inválido.');
        $result = $this->call('gradereport_user_get_grade_items', ['courseid'=>$courseId, 'userid'=>$userId]);
        if (!isset($result['usergrades']) || !is_array($result['usergrades'])) {
            throw new RuntimeException('Respuesta inesperada del libro de calificaciones.');
        }
        return $result;
    }

    /** Escritura aislada de prueba; no habilita exportaciones generales. */
    public function updateTestGrade(): void
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) throw new RuntimeException('Sincronización Moodle deshabilitada.');
        foreach (['activity','cmid','item','userid'] as $key) {
            if (!isset($map[$key]) || !is_int($map[$key]) || $map[$key]<1) throw new RuntimeException('Mapeo Moodle inválido.');
        }
        $verified=false;
        foreach ($this->courses() as $c) {
            if ((int)($c['id']??0)===316 && ($c['shortname']??'')==='ORION-TEST-NOTAS' && isset($c['visible']) && (int)$c['visible']===0) $verified=true;
        }
        if (!$verified) throw new RuntimeException('Curso de prueba no verificado.');
        $response=$this->userGradeItems(316,620);
        $valid=false;
        foreach ($response['usergrades'] as $u) {
            if ((int)$u['userid']!==620 || (int)$u['courseid']!==316) continue;
            foreach ($u['gradeitems'] as $g) {
                if ((int)$g['id']===7826 && (int)($g['cmid']??0)===16749 && ($g['itemmodule']??'')==='assign' && (int)$g['iteminstance']===3235 && isset($g['graderaw']) && (float)$g['graderaw']===8.0 && (float)$g['grademax']===10.0 && (float)$g['grademin']===0.0 && empty($g['locked']) && empty($g['gradeislocked']) && empty($g['gradeisoverridden']) && empty($g['gradeneedsupdate'])) $valid=true;
            }
        }
        if (!$valid || !empty($response['warnings'])) throw new RuntimeException('Nota remota incompatible con la prueba.');
        $status=$this->call('core_grades_update_grades', ['source'=>'orion','courseid'=>316,'component'=>'mod_assign','activityid'=>16749,'itemnumber'=>0,'grades'=>[['studentid'=>620,'grade'=>9.0]]]);
        if ($status!==0) throw new RuntimeException('Moodle no confirmó la actualización; consultar nota antes de reintentar.');
    }

    /** Consulta interna de la tarea de prueba, sin escrituras. */
    public function testAssignmentGrade(): array
    {
        return $this->assignmentGrade(3235,620);
    }

    private function assignmentGrade(int $assignment,int $user): array
    {
        $result=$this->call('mod_assign_get_grades',['assignmentids'=>[$assignment]]);
        if (!empty($result['warnings'])) throw new RuntimeException('Advertencias al consultar tarea.');
        $matches=[];
        foreach ($result['assignments']??[] as $a) {
            if ((int)$a['assignmentid']!==$assignment) continue;
            foreach ($a['grades']??[] as $g) {
                if ((int)$g['userid']===$user) $matches[]=$g;
            }
        }
        if (count($matches)!==1) throw new RuntimeException('Calificación interna no identificada de forma única.');
        return $matches[0];
    }

    /** Repara exclusivamente la discrepancia conocida del curso oculto de prueba. */
    public function repairTestAssignmentGrade(): array
    {
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED'] ?? false, FILTER_VALIDATE_BOOL)) throw new RuntimeException('Sincronización Moodle deshabilitada.');
        $verified=false;
        foreach ($this->courses() as $c) {
            if ((int)($c['id']??0)===316 && ($c['shortname']??'')==='ORION-TEST-NOTAS' && isset($c['visible']) && (int)$c['visible']===0) $verified=true;
        }
        if (!$verified) throw new RuntimeException('Curso de prueba no verificado.');
        $config=$this->call('mod_assign_get_assignments',['courseids'=>[316]]);
        $valid=false;
        foreach ($config['courses']??[] as $c) {
            if ((int)$c['id']!==316) continue;
            foreach ($c['assignments']??[] as $a) {
                if ((int)$a['id']===3235 && (int)$a['cmid']===16749 && (float)$a['grade']===10.0 && isset($a['teamsubmission'],$a['markingworkflow'],$a['markingallocation']) && empty($a['teamsubmission']) && empty($a['markingworkflow']) && empty($a['markingallocation'])) $valid=true;
            }
        }
        if (!$valid || !empty($config['warnings'])) throw new RuntimeException('Configuración de tarea incompatible.');
        $checkBook=function (): array {
            $response=$this->userGradeItems(316,620);
            if (!empty($response['warnings'])) throw new RuntimeException('Advertencias del libro.');
            foreach ($response['usergrades'] as $u) {
                if ((int)$u['userid']!==620 || (int)$u['courseid']!==316) continue;
                foreach ($u['gradeitems'] as $g) {
                    if ((int)$g['id']===7826 && (int)($g['cmid']??0)===16749 && ($g['itemmodule']??'')==='assign' && (int)$g['iteminstance']===3235 && isset($g['graderaw']) && (float)$g['graderaw']===9.0 && (float)$g['grademax']===10.0 && (float)$g['grademin']===0.0 && empty($g['locked']) && empty($g['gradeislocked']) && empty($g['gradeisoverridden']) && empty($g['gradeneedsupdate'])) return $g;
                }
            }
            throw new RuntimeException('Libro de calificaciones incompatible con la reparación.');
        };
        $checkBook();
        $before=$this->testAssignmentGrade();
        if (!isset($before['grade'],$before['attemptnumber']) || !is_numeric($before['grade']) || !in_array((float)$before['grade'],[8.0,9.0],true)) throw new RuntimeException('Nota interna inesperada.');
        if ((float)$before['grade']===8.0) {
            $this->call('mod_assign_save_grade',['assignmentid'=>3235,'userid'=>620,'grade'=>9.0,'attemptnumber'=>(int)$before['attemptnumber'],'addattempt'=>0,'workflowstate'=>'','applytoall'=>0]);
        }
        $after=$this->testAssignmentGrade();
        if (!isset($after['grade']) || (float)$after['grade']!==9.0) throw new RuntimeException('Nota interna no confirmada; no reintentar sin consultar.');
        return ['assignment'=>$after,'gradebook'=>$checkBook()];
    }


    public function correctTestAssignment(float $expected,float $note,bool $write): array
    {
        $verified=false;
        foreach ($this->courses() as $c) {
            if ((int)($c['id']??0)===316 && ($c['shortname']??'')==='ORION-TEST-NOTAS' && isset($c['visible']) && (int)$c['visible']===0) $verified=true;
        }
        if (!$verified) throw new RuntimeException('Curso de prueba no verificado.');
        return $this->correctAssignment(316,3235,16749,7826,620,$expected,$note,$write);
    }

    /** Consulta una tarea identificada por el mapeo académico, sin escritura remota. */
    public function readMappedAssignment(array $map): array
    {
        if (($map['module']??'')!=='assign') throw new RuntimeException('Actividad incompatible.');
        foreach (['course','activity','cmid','item','userid'] as $key) {
            if (!isset($map[$key]) || !is_int($map[$key]) || $map[$key]<1) throw new RuntimeException('Mapeo Moodle inválido.');
        }
        return $this->correctAssignment($map['course'],$map['activity'],$map['cmid'],$map['item'],$map['userid'],0.0,0.0,false);
    }

    public function writeMappedTestAssignment(array $map,float $expected,float $note): array
    {
        foreach (['course'=>316,'seccion_id'=>2257] as $key=>$value) {
            if (($map[$key]??null)!==$value) throw new RuntimeException('Escritura fuera del escenario aislado.');
        }
        if (($map['module']??'')!=='assign') throw new RuntimeException('Actividad incompatible.');
        $verified=false;
        foreach ($this->courses() as $c) {
            if ((int)($c['id']??0)===$map['course'] && ($c['shortname']??'')==='ORION-TEST-NOTAS' && isset($c['visible']) && (int)$c['visible']===0) $verified=true;
        }
        if (!$verified) throw new RuntimeException('Curso de prueba no verificado.');
        return $this->correctAssignment($map['course'],$map['activity'],$map['cmid'],$map['item'],$map['userid'],$expected,$note,true);
    }

    private function correctAssignment(int $course,int $assignment,int $cmid,int $item,int $user,float $expected,float $note,bool $write): array
    {
        if (!is_finite($note) || $note<0 || $note>10) throw new RuntimeException('Nota inválida.');
        $config=$this->call('mod_assign_get_assignments',['courseids'=>[$course]]);
        $valid=false;
        foreach ($config['courses']??[] as $c) {
            if ((int)$c['id']!==$course) continue;
            foreach ($c['assignments']??[] as $a) {
                if ((int)$a['id']===$assignment && (int)$a['cmid']===$cmid && (float)$a['grade']===10.0 && isset($a['teamsubmission'],$a['markingworkflow'],$a['markingallocation']) && !$a['teamsubmission'] && !$a['markingworkflow'] && !$a['markingallocation']) $valid=true;
            }
        }
        if (!$valid || !empty($config['warnings'])) throw new RuntimeException('Tarea incompatible.');
        $read=function() use ($course,$assignment,$cmid,$item,$user): array {
            $response=$this->userGradeItems($course,$user);
            $matches=[];
            foreach ($response['usergrades'] as $u) {
                if ((int)$u['userid']!==$user || (int)$u['courseid']!==$course) continue;
                foreach ($u['gradeitems'] as $g) {
                    if ((int)$g['id']===$item && (int)($g['cmid']??0)===$cmid && ($g['itemmodule']??'')==='assign' && (int)$g['iteminstance']===$assignment && isset($g['graderaw']) && is_numeric($g['graderaw']) && (float)$g['grademax']===10.0 && (float)$g['grademin']===0.0 && empty($g['locked']) && empty($g['gradeislocked']) && empty($g['gradeisoverridden']) && empty($g['gradeneedsupdate'])) $matches[]=$g;
                }
            }
            $internal=$this->assignmentGrade($assignment,$user);
            if (count($matches)!==1 || !empty($response['warnings']) || !isset($internal['grade'],$internal['attemptnumber']) || (float)$internal['grade']!==(float)$matches[0]['graderaw']) throw new RuntimeException('Nota remota no conciliada.');
            return ['assignment'=>$internal,'gradebook'=>$matches[0]];
        };
        $before=$read();
        if (!$write) return $before;
        if (!filter_var($_ENV['MOODLE_SYNC_ENABLED']??false,FILTER_VALIDATE_BOOL) && !filter_var($_ENV['MOODLE_TEST_CORRECTIONS_ENABLED']??false,FILTER_VALIDATE_BOOL)) throw new RuntimeException('Escritura Moodle deshabilitada.');
        if ((float)$before['assignment']['grade']!==$expected) throw new RuntimeException('La nota remota cambió.');
        $this->call('mod_assign_save_grade',['assignmentid'=>$assignment,'userid'=>$user,'grade'=>$note,'attemptnumber'=>(int)$before['assignment']['attemptnumber'],'addattempt'=>0,'workflowstate'=>'','applytoall'=>0]);
        $after=$read();
        if ((float)$after['assignment']['grade']!==$note) throw new RuntimeException('Corrección no confirmada.');
        return $after;
    }

    private function read(string $function): array
    {
        return $this->call($function, []);
    }

    private function call(string $function, array $params): array|int|null
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('La extensión PHP cURL no está habilitada.');
        }
        $ch = curl_init($this->endpoint);
        if ($ch === false) {
            throw new RuntimeException('No fue posible iniciar la conexión Moodle.');
        }
        try {
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query(array_merge([
                    'wstoken' => $this->token,
                    'wsfunction' => $function,
                    'moodlewsrestformat' => 'json',
                ], $params)),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $response = curl_exec($ch);
            if ($response === false) {
                throw new RuntimeException('Error de conexión Moodle: ' . curl_error($ch));
            }
            $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($http !== 200) {
                throw new RuntimeException('Moodle respondió HTTP ' . $http . '.');
            }
            $data = json_decode($response, true);
            if ($function === 'mod_assign_save_grade' && $data === null && json_last_error() === JSON_ERROR_NONE) return null;
            if ($function === 'core_grades_update_grades' && is_int($data)) return $data;
            if (!is_array($data)) {
                throw new RuntimeException('Moodle no devolvió JSON válido.');
            }
            if (isset($data['exception'])) {
                $code = (string)($data['errorcode'] ?? $data['exception']);
                $message = (string)($data['message'] ?? 'Error desconocido');
                throw new RuntimeException('Moodle (' . $code . '): ' . $message);
            }
            return $data;
        } finally {
            curl_close($ch);
        }
    }
}
