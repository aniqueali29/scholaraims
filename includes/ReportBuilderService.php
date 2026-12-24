<?php
declare(strict_types=1);

/** Aggregate-only reports. All SQL identifiers and expressions originate here. */
final class ReportBuilderService
{
    public const SOURCES = [
        'attendance'=>['Scan status','Attendance date'],
        'admissions'=>['Voucher stage','Issue date'],
        'collections'=>['Payment method','Payment date'],
        'dues'=>['Due status','Invoice due date'],
        'loans'=>['Due status','Loan due date'],
        'enrollment'=>['Class','Enrollment date']
    ];

    public const COLUMNS = [
        'count'=>'Records','share'=>'Share (%)','first'=>'First date','last'=>'Last date',
        'amount'=>'Amount','average'=>'Average amount','min'=>'Minimum amount','max'=>'Maximum amount'
    ];
    private const MONEY = ['amount','average','min','max'];
    private const OPERATORS = ['contains'=>'contains','eq'=>'equals','ne'=>'excludes','gte'=>'at least','lte'=>'at most'];

    public static function options(string $type): array
    {
        $columns=self::COLUMNS;
        $fields=['category'=>self::SOURCES[$type][0]];
        if ($type==='enrollment') $fields+=['section'=>'Section','shift'=>'Shift'];
        if (in_array($type,['dues','collections'],true)) $fields['amount']='Record amount';
        else $columns=array_diff_key($columns,array_flip(self::MONEY));
        return compact('columns','fields')+['operators'=>self::OPERATORS];
    }

    private static function items(mixed $value,int $max): array
    {
        if (is_string($value)) $value=json_decode($value,true,5);
        if (!is_array($value) || !array_is_list($value) || count($value)>$max) {
            throw new InvalidArgumentException('Check the selected columns and filters.');
        }
        return $value;
    }

    public static function definition(array $input,string $type): array
    {
        $title=trim((string)($input['title'] ?? ''));
        $filter=trim((string)($input['filter'] ?? ''));
        $period=$input['period'] ?? 'auto';
        $grouping=$input['grouping'] ?? 'category';
        $sort=$input['sort'] ?? 'label';
        $money=in_array($type,['dues','collections'],true);
        $metric=$money ? ($input['metric'] ?? 'both') : 'count';
        $groups=['category','day','month'];
        if ($type==='enrollment') $groups=array_merge($groups,['section','shift']);
        if (mb_strlen($title)>80 || mb_strlen($filter)>60 ||
            !in_array($period,['auto','fixed','rolling','previous_month'],true) ||
            !in_array($grouping,$groups,true) || !in_array($sort,['label','count','descending'],true) ||
            !in_array($metric,['both','count'],true)) {
            throw new InvalidArgumentException('Check the report name, grouping and filters.');
        }
        $start=$end=null;
        $days=null;
        if ($period==='fixed') {
            $start=$input['start'] ?? '';
            $end=$input['end'] ?? '';
            foreach ([$start,$end] as $date) {
                if (!is_string($date) || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D',$date) ||
                    DateTimeImmutable::createFromFormat('!Y-m-d',$date)?->format('Y-m-d')!==$date) {
                    throw new InvalidArgumentException('Enter two valid calendar dates.');
                }
            }
            if ($end<$start) throw new InvalidArgumentException('The end date must be on or after the start date.');
        } elseif ($period==='rolling') {
            $days=filter_var($input['days'] ?? null,FILTER_VALIDATE_INT);
            if (!$days || $days<1 || $days>366) throw new InvalidArgumentException('Choose between 1 and 366 days.');
        }
        $options=self::options($type);
        $columns=self::items($input['columns'] ?? ($metric==='both'?['count','amount']:['count']),8);
        $series=$input['series'] ?? '';
        $chart=$input['chart'] ?? 'none';
        $match=$input['match'] ?? 'all';
        $group_email=!empty($input['group_email']);
        foreach ($columns as $column) {
            if (!is_string($column) || !isset($options['columns'][$column])) throw new InvalidArgumentException('Invalid report column.');
        }
        $measures=array_values(array_diff($columns,['first','last']));
        if ($series==='') $series=$measures[0] ?? '';
        if (!$measures || count(array_unique($columns))!==count($columns) || !in_array($series,$measures,true)
            || !in_array($chart,['none','bar','line'],true) || !in_array($match,['all','any'],true)) {
            throw new InvalidArgumentException('Select a numeric column and a valid chart measure.');
        }
        $rules=[];
        foreach (self::items($input['rules'] ?? [],6) as $rule) {
            $field=$rule['field'] ?? null;
            $op=$rule['op'] ?? null;
            $value=$rule['value'] ?? null;
            if (!is_string($field) || !isset($options['fields'][$field]) || !is_string($value) ||
                trim($value)==='' || mb_strlen($value)>60 ||
                !in_array($op,$field==='amount'?['eq','gte','lte']:['contains','eq','ne'],true) ||
                ($field==='amount' && !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',$value))) {
                throw new InvalidArgumentException('Check each filter field, comparison and value.');
            }
            $value=trim($value);
            $rules[]=compact('field','op','value');
        }
        return compact('title','period','start','end','days','grouping','filter','metric','sort',
            'columns','rules','match','chart','series','group_email');
    }

    public static function range(array $def,string $type,string $frequency,DateTimeImmutable $today): array
    {
        $end=$today->format('Y-m-d');
        if ($def['period']==='fixed') return [$def['start'],$def['end']];
        if ($def['period']==='previous_month') return [
            $today->modify('first day of last month')->format('Y-m-d'),
            $today->modify('last day of last month')->format('Y-m-d')
        ];
        if ($def['period']==='auto' && in_array($type,['enrollment','dues','loans'],true)) return [null,null];
        $days=$def['days'] ?? match($frequency) {'weekly'=>7,'monthly'=>30,default=>1};
        return [$today->modify('-'.($days-1).' days')->format('Y-m-d'),$end];
    }

    public static function build(mysqli $db,int $tenant,array $s,array $user,string $session,string $fallback): array
    {
        $type=$s['report_type'];
        $def=self::definition(json_decode($s['definition_json'] ?? '{}',true,16,JSON_THROW_ON_ERROR),$type);
        $now=new DateTimeImmutable('now',new DateTimeZone($s['timezone']));
        $today=$now->format('Y-m-d');
        [$start,$end]=self::range($def,$type,$s['frequency'],$now);
        [$category,$dateLabel]=self::SOURCES[$type];
        $range=$start ? $dateLabel.' · '.($start===$end ? $end : "$start – $end") : 'As of '.$today;
        $args=[$tenant,$s['session_id']];
        $source=match ($type) {
            'attendance'=>"SELECT status AS label,att_date AS event_day FROM global_attendance WHERE institution_id=? AND session_id=?",
            'admissions'=>"SELECT workflow_status AS label,issue_date AS event_day FROM admission_form_vouchers WHERE institution_id=? AND session_id=?",
            'enrollment'=>"SELECT class_name AS label,section,shift,enrollment_date AS event_day FROM students
                WHERE institution_id=? AND session_id=? AND status='active'",
            'loans'=>"SELECT CASE WHEN t.due_date<? THEN 'Overdue' WHEN t.due_date=? THEN 'Due today' ELSE 'Upcoming' END AS label,
                t.due_date AS event_day FROM library_transactions t INNER JOIN students st
                ON st.id=t.student_id AND st.institution_id=t.institution_id
                WHERE t.institution_id=? AND st.session_id=? AND t.borrower_type='student'
                AND t.return_date IS NULL AND t.status IN ('issued','overdue')",
            'dues'=>"SELECT IF(due_date<?,'Overdue','Current') AS label, due_date AS event_day,total_amount-paid_amount AS amount
                FROM fee_invoices WHERE institution_id=? AND session_id=? AND status IN ('unpaid','partial','overdue')
                AND total_amount>paid_amount",
            'collections'=>"SELECT CONVERT(payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci AS label,
                payment_date AS event_day,amount FROM fee_payments WHERE institution_id=? AND session_id=? AND status='captured'
                UNION ALL SELECT CONVERT(COALESCE(payment_method,'cash') USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                DATE(paid_at),paid_amount FROM admission_form_vouchers WHERE institution_id=? AND session_id=? AND status='paid' AND paid_amount>0"
        };
        $args=match($type) {
            'collections'=>[...$args,...$args], 'dues'=>[$today,...$args], 'loans'=>[$today,$today,...$args], default=>$args
        };
        [$expr,$heading]=match($def['grouping']) {
            'category'=>['label',$category], 'day'=>['event_day',$dateLabel],
            'month'=>["DATE_FORMAT(event_day,'%Y-%m')",'Month'],
            'section'=>['section','Section'], 'shift'=>['shift','Shift']
        };
        $where=[];
        if ($start!==null) {
            $where[]='event_day BETWEEN ? AND ?';
            array_push($args,$start,$end);
        }
        if ($def['filter']!=='') {
            $where[]="LOCATE(LOWER(?),LOWER(REPLACE(label,'_',' ')))>0";
            $args[]=$def['filter'];
            $range.=' · '.$category.' contains '.$def['filter'];
        }
        $conditions=$descriptions=[];
        foreach ($def['rules'] as $rule) {
            ['field'=>$field,'op'=>$op,'value'=>$value]=$rule;
            $column=match($field) {'category'=>'label','section'=>'section','shift'=>'shift','amount'=>'amount'};
            $text="LOWER(REPLACE(COALESCE($column,''),'_',' '))";
            $conditions[]=$field==='amount' ? 'amount '.['eq'=>'=','gte'=>'>=','lte'=>'<='][$op].' CAST(? AS DECIMAL(14,2))'
                : match($op) {
                    'contains'=>"LOCATE(LOWER(?),$text)>0", 'ne'=>"LOCATE(LOWER(?),$text)=0", 'eq'=>"$text=LOWER(?)"
                };
            $args[]=$value;
            $descriptions[]=self::options($type)['fields'][$field].' '.self::OPERATORS[$op].' '.$value;
        }
        if ($conditions) {
            $join=$def['match']==='all'?' AND ':' OR ';
            $where[]='('.implode($join,$conditions).')';
            $range.=' · '.implode($join,$descriptions);
        }
        $columns=$def['columns'];
        $money=(bool)array_intersect(self::MONEY,$columns);
        $order=match ($def['sort']) {'label'=>'bucket','descending'=>'bucket DESC','count'=>'records DESC,bucket'};
        $sql="SELECT COALESCE(NULLIF(TRIM($expr),''),'Unassigned') AS bucket,COUNT(*) AS records,
            MIN(event_day) AS first_day,MAX(event_day) AS last_day".
            ($money?',SUM(amount) AS amount,MIN(amount) AS low,MAX(amount) AS high':'')." FROM ($source) AS source_rows".
            ($where?' WHERE '.implode(' AND ',$where):'')." GROUP BY bucket ORDER BY $order";
        $stmt=$db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) throw new RuntimeException('Report query failed');
        $headers=[$heading];
        $moneyColumns=[];
        foreach ($columns as $key) {
            $financial=in_array($key,self::MONEY,true);
            if ($financial) $moneyColumns[]=count($headers);
            $headers[]=self::COLUMNS[$key].($financial?' ('.$user['currency_code'].')':'');
        }
        $data=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $recordCount=array_sum(array_column($data,'records'));
        $extreme=static function(string $key,bool $max=false) use ($data) {
            $values=array_filter(array_column($data,$key),static fn($v)=>$v!==null);
            return !$values ? null : ($max?max($values):min($values));
        };
        $data[]=['bucket'=>'Total','records'=>$recordCount,'first_day'=>$extreme('first_day'),'last_day'=>$extreme('last_day',true),
            'amount'=>array_sum(array_map(static fn($r)=>round((float)($r['amount'] ?? 0)*100),$data))/100,
            'low'=>$extreme('low'),'high'=>$extreme('high',true)];
        $rows=[];
        foreach ($data as $row) {
            $count=(int)$row['records'];
            $line=[ucfirst(str_replace('_',' ',$row['bucket']))];
            foreach ($columns as $key) {
                $line[]=match($key) {
                    'count'=>$count,'share'=>$recordCount?round(100*$count/$recordCount,2):0,
                    'first'=>$row['first_day'] ?? '—','last'=>$row['last_day'] ?? '—',
                    'amount'=>(float)$row['amount'],'average'=>$count?round($row['amount']/$count,2):0,
                    'min'=>$row['low']===null?'—':(float)$row['low'],'max'=>$row['high']===null?'—':(float)$row['high']
                };
            }
            $rows[]=$line;
        }
        $chart=$def['chart'];
        $series=1+array_search($def['series'],$columns,true);
        $title=$def['title']!=='' ? $def['title'] : $fallback;
        $institution=$user['institution_name'];
        $generated=$now->format('d M Y H:i T');
        return compact('title','institution','session','range','generated','headers','rows','chart','series','recordCount','moneyColumns');
    }
}
