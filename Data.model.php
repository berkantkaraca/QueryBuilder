<?php
class DataModel extends SimpleModel{
    public $id;
    public $user_query;
    public $table_query;
    public $chart_query;
    public $xAxis;
    public $yAxis;
    

    protected $tableName = 'data';
    protected $primaryKey = ['id'];
}
