<?php
class QueryBuilderHistoryController extends SimpleController{
    public function saveToHistory($userQuery, $gptTableQuery, $gptChartQuery, $xAxis, $yAxis)
    {
        $sessionID = isset($_POST['sessionID']) ? $_POST['sessionID'] : uniqid();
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
            'gpt_table_query' => json_encode($gptTableQuery),
            'gpt_chart_query' => $gptChartQuery,
            'xAxis' => $xAxis,
            'yAxis' => $yAxis,
            'operation_date'=> date('Y-m-d H:i:s')
        ]);
        $data = $this->sdk()->db()->insert($historyMessageModel);

        return $data;
    }
    
    public function getHistories() 
    {
        $historyModel = new QueryBuilderHistoryModel(['all' => '' ]);
        $historyModel->orderBy('operation_date');
        $data = $this->sdk()->db()->select($historyModel);

        return $data;
    }

    public function getHistoryMessages($sessionID) 
    {
        $historyMessageModel = new QueryBuilderHistoryMessageModel(['session_id' => $sessionID]);
        $data = $this->sdk()->db()->select($historyMessageModel);

        return $data;
    }
}
