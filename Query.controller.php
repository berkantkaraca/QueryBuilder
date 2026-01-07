<?php
class QueryController extends SimpleController{

    public function getData()
    {
        $model = new DataModel(['all' => '']);
        $model->limit();
        $data = $this->sdk()->db()->select($model) ?? false;
        $userQuery = $data[0]->user_query;
        $xAxis = $data[0]->xAxis;
        $yAxis = $data[0]->yAxis;

        $tableQuery = json_decode($data[0]->table_query, true);
        $tableData = $this->selectColumns($this->getTableData($tableQuery), $tableQuery) ?? [];

        $chartQuery = json_decode($data[0]->chart_query,true);
        $chartData = $this->selectColumns($this->getTableData($chartQuery), $chartQuery) ?? [];

        $record = $this->saveToHistory($userQuery, json_encode($tableQuery), json_encode($chartQuery), $xAxis, $yAxis);

        sleep(rand(3,5));

        if ($data) {
            $deleteModel = new DataModel(['id' => $data[0]->id]);
            $this->sdk()->db()->delete($deleteModel);
        }

        return [
            'user_query' => $userQuery,
            'gpt_table_query' => $data[0]->table_query,
            'gpt_chart_query' => $data[0]->chart_query,
            'session_id' => $record['session_id'],
            'history' => $record['record'],
            'table_data' =>  $tableData,
            'chart_data' =>  [
                'xAxis' => $xAxis,
                'yAxis' => $yAxis,
                'data' =>  $chartData,
            ]
        ];
    }

    public function getTableData($query)
    {
        if (is_null($query)) {
            return null;
        }

        $modelName = $query['FROM'] == 'payments' ? 'PaymentModel' : 'SubscriptionsModel';
        $model = new $modelName();

        if(isset($query['WHERE'])) {
            $model->where($query['WHERE']);
        } else {
            $model->where('1 = 1');
        }

        if(isset($query['GROUP BY'])) {
            $columns = explode(", ", $query['GROUP BY']);
            $model->groupBy($columns);
        }

        if(isset($query['ORDER BY'])) {
            $model->groupBy($query['ORDER BY']);
        }

        if(isset($query['HAVING'])) {
            $model->groupBy($query['HAVING']);
        }

        $model->setFetchColumns([$query['SELECT']]);
        $data = $this->sdk()->db()->select($model) ?? [];

        return $data;
    }

    public function selectColumns($tableData, $query)
    {
        if($query['SELECT'] == '*'){
            return $tableData;
        }

        $columns = explode(",", $query['SELECT']);
        $result = [];

        foreach ($tableData as $data) {
            $selectedData = [];
            for ($i=0; $i < count($columns); $i++) {
                $column = trim($columns[$i]);
                $selectedData[$columns[$i]] = $data->$column;
            }
            $result [] = $selectedData;
        }

        return $result;
    }

    public function saveToHistory($userQuery, $gptTableQuery, $gptChartQuery, $xAxis, $yAxis)
    {
        $sessionID = '66debcf36ed07';
        $historyModel = new QueryBuilderHistoryModel(['session_id' => $sessionID]);

        if($this->sdk()->db()->select($historyModel)){
            $data = $this->saveChat($userQuery, $gptTableQuery, $gptChartQuery, $sessionID, $xAxis, $yAxis);
        }else{
            date_default_timezone_set('Europe/Istanbul');
            $historyModel = new QueryBuilderHistoryModel([
                'session_id' => $sessionID,
                'title' => $userQuery,
                'operation_date'=> date('Y-m-d H:i:s'),
            ]);
            $this->sdk()->db()->insert($historyModel);
            $data = $this->saveChat($userQuery, $gptTableQuery, $gptChartQuery, $sessionID, $xAxis, $yAxis);
        }

        return[
            'session_id' => $sessionID,
            'record' => $data ? 'Record added' : 'Record failed to add'
        ];
    }

    public function saveChat($userQuery, $gptTableQuery, $gptChartQuery, $sessionID, $xAxis, $yAxis)
    {
        date_default_timezone_set('Europe/Istanbul');
        $historyMessageModel = new QueryBuilderHistoryMessageModel([
            'session_id' => $sessionID,
            'user_query' => $userQuery,
            'gpt_table_query' => $gptTableQuery,
            'gpt_chart_query' => $gptChartQuery,
            'xAxis' => $xAxis,
            'yAxis' => $yAxis,
            'operation_date'=> date('Y-m-d H:i:s')
        ]);
        $data = $this->sdk()->db()->insert($historyMessageModel);

        return $data;
    }

}
