 <?php
class QueryBuilderController extends SimpleController{
    private $apiKey = 'ADD_GPT_API_KEY_HERE';

    public function getTableDataV2($query) 
    {
        if (is_null($query)) return 'nulla';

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
            $columns = explode(", ", $query['ORDER BY']);
            $model->groupBy($columns);
        }

        $model->setFetchColumns([$query['SELECT']]);
        try {
            $data = $this->sdk()->db()->select($model) ?? [];
        } catch (Exception $e) {
            throw new Exception('No data');
        }
        $data = $this->selectColumns($data, $query);

        return $data;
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
        //TODO: eror model yazılabilir

        return $data;
    }

    private function selectColumns($tableData, $query)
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

    public function selectColumnsV2($tableData, $query)
    {
        if ($query['SELECT'] == '*') {
            return $tableData;
        }

        $columns = explode(",", $query['SELECT']);
        $distinct = false;
        $result = [];

        // Check DISTINCT keyword and clean up columns
        foreach ($columns as &$column) {
            $column = trim($column);
            if (strpos($column, 'DISTINCT') !== false) {
                $distinct = true;
                $column = str_replace('DISTINCT', '', $column);
                $column = trim($column);
            }
        }

        foreach ($tableData as $data) {
            $selectedData = [];
            foreach ($columns as $column) {
                if (property_exists($data, $column)) {
                    $selectedData[$column] = $data->$column;
                } else {
                    $selectedData[$column] = null;
                }
            }
            $result[] = $selectedData;
        }
        
        if ($distinct) {
            $result = array_unique($result, SORT_REGULAR);
        }

        return $result;
    }

    private function getChartData($userQuery, $model = 'gpt-3.5-turbo')
    {
        $gptMessages [] = ['role' => 'system', 'content' => $this->chartSystemPrompt($this->getTableSchema())];
        $gptMessages [] = ["role" => "user", "content" => 'You must not use WHERE command and HAVING command while genarating SQL code. Prepare SQL query for this request: ' . $userQuery];

        $response = json_decode($this->connectChatGpt($gptMessages, $model), true);
        $gptChartQuery = json_decode($response['choices'][0]['message']['content'], true);

        $paymentModel = new PaymentModel(['all' => '']);
        if(isset($gptChartQuery['query']['WHERE'])) {
            $paymentModel->where($gptChartQuery['query']['WHERE']);
        } else {
            $paymentModel->where('1 = 1');
        }

        if(isset($gptChartQuery['query']['GROUP BY'])) {
            $columns = explode(", ", $gptChartQuery['query']['GROUP BY']);
            $paymentModel->groupBy($columns);
        }

        if(isset($gptChartQuery['query']['ORDER BY'])) {
            $paymentModel->groupBy($gptChartQuery['query']['ORDER BY']);
        }
        
        if(isset($gptChartQuery['query']['HAVING'])) {
            $paymentModel->groupBy($gptChartQuery['query']['HAVING']);
        }
        $paymentModel->setFetchColumns([$gptChartQuery['query']['SELECT']]);
        $chartData = $this->selectColumns($this->sdk()->db()->select($paymentModel), $gptChartQuery['query']) ?? [];

        return [
            'xAxis' => $gptChartQuery['chartTitle']['xAxis'],
            'yAxis' => $gptChartQuery['chartTitle']['yAxis'],
            'gpt_chart_query' => json_encode($gptChartQuery['query']),
            'chart_data' => $chartData,
        ];
    }

    public function createSuggestion($model = 'gpt-3.5-turbo')
    {
        if (isset($_POST['userInput'])) {
            $userInput = $_POST['userInput'];
            
            if ($userInput == 'Add') {
                sleep(1);
                return [
                    'Add gateway information',
                    'Add payment status information',
                    'Add period information'
                ];
            }

        } else {
            return new ErrorModel([
                'code' => '404',
                'errorDetails' => 'Missing user input.',
            ]);
        }

        $gptMessages [] =  ['role' => 'system', 'content' => $this->suggestionSystemPrompt($this->getTableSchema())];
        $gptMessages [] = ["role" => "user", "content" => '"""' . $userInput . '"""'];

        $response = json_decode($this->connectChatGpt($gptMessages, $model), true);
        $suggestionData = json_decode($response['choices'][0]['message']['content'], true);

        return $suggestionData;
    }

    public function createPromt($model = 'gpt-3.5-turbo')
    {
        if (isset($_POST['query'])) {
            $userQuery = $_POST['query'];
        } else {
            return new ErrorModel([
                'code' => '404',
                'errorDetails' => 'Missing query.',
            ]);
        }

        if (isset($_POST['sessionID'])) {
            $sessionID = $_POST['sessionID'];
        }

        $gptPrompt = $this->createSystemPrompt($this->getTableSchema());
        $userPromt = '"""' . $userQuery . '"""';
        $stopProperty = ['\n', '\"','```sql','```' ];

        if(isset($sessionID)){
            $chatMessages = $this->getAllChatHistory($sessionID);
            $gptMessages [] = ['role' => 'system', 'content' => $gptPrompt];
            for ($i=0; $i < count($chatMessages['user_messages']); $i++) { 
                $gptMessages[] = ['role' => 'user', 'content' => $chatMessages['user_messages'][$i]];
                $gptMessages[] = ['role' => 'assistant', 'content' => $chatMessages['assistant_messages'][$i]];
            }
            $gptMessages[] = ["role" => "user", "content" => $userPromt];
        } else{
            $gptMessages [] =  ['role' => 'system', 'content' => $gptPrompt];
            $gptMessages[] = ["role" => "user", "content" => $userPromt];
        }

        $response = json_decode($this->connectChatGpt($gptMessages, $model, $stopProperty), true);
        $gptTableQuery = json_decode($response['choices'][0]['message']['content'], true);
        $tableData = $this->selectColumns($this->getTableData($gptTableQuery), $gptTableQuery);
        $chartData = $this->getChartData($userQuery);
        $record = $this->sdk()->controller('QueryBuilderHistory')->saveToHistory($userQuery, $gptTableQuery, $chartData['gpt_chart_query'], $chartData['xAxis'], $chartData['yAxis']);

        return [
            'user_query' => $userQuery,
            'gpt_table_query' => json_encode($gptTableQuery),
            'gpt_chart_query' => $chartData['gpt_chart_query'],
            'session_id' => $record['session_id'],
            'history' => $record['record'],
            'table_data' =>  $tableData,
            'chart_data' =>  [
                'xAxis' => $chartData['xAxis'],
                'yAxis' => $chartData['yAxis'],
                'data' => $chartData['chart_data'],
            ]
        ];
    }

    private function connectChatGpt($messages, $model, $stopProperty = null)
    {
        $apiKey = $this->apiKey;
        $data = array(
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => 4000,
            'temperature' => 0.7,
            'top_p' => 1,
            'n' => 1,
            'stop' => $stopProperty,
        );
        
        $headers = array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey,);
        $url = 'https://api.openai.com/v1/chat/completions';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        $response = curl_exec($ch);
        curl_close($ch);

        return $response;
    }

    private function getAllChatHistory($sessionID)
    {
        $messages = $this->sdk()->controller('QueryBuilderHistory')->getHistoryMessages($sessionID);

        foreach($messages as $messageKey => $messageValue){
            $userMessages[$messageKey] = $messageValue->user_query;
            $assistantMessages[$messageKey] = $messageValue->gpt_table_query;
        }
        
        return [
            'user_messages' => $userMessages,
            'assistant_messages' => $assistantMessages
        ];
    }

    public function postLastMessage()
    {
        if (isset($_POST['sessionID'])) {
            $sessionID = $_POST['sessionID'];
        } else {
            return new ErrorModel([
                'code' => '404',
                'errorDetails' => 'Missing session ID.',
            ]);
        }

        $historyMessageModel = new QueryBuilderHistoryMessageModel(['session_id' => $sessionID]);
        $historyMessageModel->orderBy('operation_date')->limit();
        $lastMessageData = $this->sdk()->db()->select($historyMessageModel);

        $gptTableQuery = json_decode($lastMessageData[0]->gpt_table_query, true);
        $tableData = $this->selectColumns($this->getTableData($gptTableQuery), $gptTableQuery);

        $gptChartQuery = json_decode($lastMessageData[0]->gpt_chart_query, true);
        $paymentModel = new PaymentModel(['all' => '']);
        $paymentModel -> setFetchColumns([$gptChartQuery['SELECT']]);
        $paymentModel -> groupBy($gptChartQuery['GROUP BY']);
        $chartData = $this->selectColumns($this->sdk()->db()->select($paymentModel), $gptChartQuery) ?? [];

        return [
            'user_query' => $lastMessageData[0]->user_query,
            'gpt_table_query' => json_encode($gptTableQuery),
            'gpt_chart_query' => json_encode($gptChartQuery),
            'session_id' => $sessionID,
            'table_data' =>  $tableData,
            'chart_data' =>  [
                'xAxis' => $lastMessageData[0]->xAxis,
                'yAxis' => $lastMessageData[0]->yAxis,
                'data' => $chartData,
            ]
        ];
    }

    private function getTableSchema()
    {
return '+ Table: payments
- id: bigint unsigned, primary key
- date_time: datetime, not null
- operation_date: datetime, not null
- action: enum("cancel", "eot", "failed", "modify", "payment", "refund", "signup"), not null
- gateway: enum("ADYEN", "ADYENAU", "ADYENCA", "ADYENUS", "CHECK", "FASTSPRING", "FASTSPRING_CA", "IOS_IAP", "PAYPAL_US", "STRIPE", "STRIPE_US", "PAYPAL", "PLIMUS", "SAASY", "STRIPE"), not null
- username: varchar(31), not null
- total: float, not null
- period: enum("1 MONTH", "1 YEAR", "2 YEARS"), not null
- plan: enum("PREMIUM", "OLDPREMIUM", "ECONOMY", "PROFESSIONAL", "ENTERPRISE", "BRONZE", "SILVER", "GOLD", "PLATINUM", "STORAGE"), null
- currency: enum("USD", "AUD", "DKK", "INR", "EUR", "TRY", "BRL"), not null
- payment_status: enum("Completed", "Denied", "Failed", "Pending", "Refunded"), not null
- subscription_id: varchar(200), not null
- invoice_id: varchar(255), not null
- amount_paid: float, not null
- amount_net: float, not null
- amount_fee: float, not null
- discount_amount: float, not null
- tax_amount: float, not null
- tax_rate: float, not null
- tax_citycode: enum("NE 8081", "2020186", "San Francisco", "2220095"), not null
- tax_meta: text, not null
- country: varchar(31), not null
- state: varchar(31), not null
- zip: varchar(10), not null
- card_network: enum("VISA", "MASTERCARD"), not null
- card_type: enum("CREDIT", "creditcard", "paypal"), not null
- pricing_plan_type: varchar(63), null
- current_discount: varchar(63), null
- process_type: enum("cancel", "downgrade", "eot", "failed", "full", "initial", "modify", "partial", "period_switch", "reactivate", "refund", "renewal", "upgrade"), null
- note: text, not null
- ip: varchar(200), not null';
    }

    private function createSystemPrompt($tablesInfo) 
    {
        return 'You will be provided with a question delimited by triple quotes.
You are a highly skilled SQL query builder assistant with expertise in handling complex database schemas. Your task is to create SQL queries to the user\'s questions according to the following schema: ' . $tablesInfo .
'Break the SQL code into chunks and return each chunk as key : value in JSON stringified format. Provide output in JSON format as follows: {\"SELECT\": \"columns\",\"FROM\": \"table_name\"}. 
Before generating the SQL code, you should pay attention to the following criterias:
- Focus on the schema provided and ensure that the generated SQL code is efficient, follows best practices, and adheres to the schema\'s constraints. 
- You should never use \'JOIN\' in your SQL query
- You should never use subquery in your SQL query
- You should never use \'IN\' in your SQL query
- You should never use \'NOT IN\' in your SQL query';
    }

    private function suggestionSystemPrompt($tablesInfo) 
    {
        return 'You are a very skilled sentence completionist. You will be given a sentence delimited by triple quotation marks. Suggest three different ways of finishing this sentence.  Your task is to suggest three different ways of ending the given sentence, adhering to the following scheme: ' . $tablesInfo .
'Focus on the provided schema and make sure that the sentences you create are efficient and follow best practices while adhering to the constraints of the schema. After adding to the given sentence, you should write the whole sentence. Provide output in JSON format as follows: {\"0\":\"<user sentence> <Suggestion 1>\",\"1\":\"<user sentence> <Suggestion 2>\",\"2\":\"<user sentence> <Suggestion 3>\"}
You should pay attention to the following criteria before making a suggestion:
-You should never use SQL code in your query
-You should never use table schema column names and table name
-You should never use numbered list items or bullets, only pure strings that link using \n
-Each sentence you create should be queryable from the schema given above
-Avoid generic terms and provide actionable details based on the schema
-You should never repeat the same sentence
-You should never repeat the same meaning';
    }

    private function chartSystemPrompt($tablesInfo) 
    {
        return 'You are a highly skilled SQL query builder assistant with expertise in handling complex database schemas. Your task is to generate general SQL queries based on the user\'s requests. You must not use WHERE command and HAVING command while genarating SQL code. Focus on the schema provided and ensure that the generated SQL code is efficient, follows best practices, and adheres to the schema\'s constraints. Schema: ' . $tablesInfo .
'Following the diagram above, respond in JSON stringified format with SQL code. The sql query you will create should contain 2 columns. For the first column you have to choose only one column name from the user\'s request. For example, the user may ask for specific fields like \'country, state, username etc\'. You have to choose one of these fields. The second column should have a numeric value using the Count, Avg functions. Your response must include more than one row. We willl use this query for the drawing Highchart, so you should not use WHERE command and HAVING command while genarating SQL code. You should give also xAxis, yAxis name. Break the SQL code into chunks and return each chunk as a key : value in JSON stringified format. For example {\'chartTitle\' : {\'xAxis\' : \'{X Axis}\',\'yAxis\' : \'{Y Axis}\'},\'query\' : {\'SELECT\' : \'{columnName}, {any Aggregate Functions}\', \'FROM\' : \'{tableName}\', \'GROUP BY\' : \'{columnName}\' }}. Ensure clarity, accuracy and adherence to SQL best practices in your answers.';
    }
}
