<?php

$router->post('querybuilder/last-message', function() use (&$sdk) 
{
    $data = $sdk->controller('QueryBuilder')->postLastMessage();

    return ['message' => 'success', 'content' =>  $data];
});

$router->post('querybuilder/suggestion', function() use (&$sdk) 
{
    $data = $sdk->controller('QueryBuilder')->createSuggestion();

    return ['message' => 'success', 'content' => $data];
});

$router->post('querybuilder', function() use (&$sdk) 
{
    $data = $sdk->controller('QueryBuilder')->createPromt();

    return ['message' => 'success', 'content' => $data];
});

$router->get('querybuilder/#sessionID', function($sessionID) use (&$sdk) 
{
    $data = $sdk->controller('QueryBuilderHistory')->getHistoryMessages($sessionID);

    return ['message' => 'success', 'content' =>  $data];
});

$router->get('querybuilder', function() use (&$sdk) 
{
    $data = $sdk->controller('QueryBuilderHistory')->getHistories();

    return ['message' => 'success', 'content' =>  $data];
});
