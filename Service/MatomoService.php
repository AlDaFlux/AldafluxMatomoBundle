<?php

namespace Aldaflux\AldafluxMatomoBundle\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use Doctrine\Common\Collections\ArrayCollection;


use Symfony\Bundle\FrameworkBundle\DataCollector\AbstractDataCollector;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;



class MatomoService  
{

    
    protected $logs;
    protected $nbErrorLogs;
    
    protected $site;
    protected $tokenAuth;
    
    protected $siteId;
    protected $siteIds;
    
    protected $backgroundColor;

    public function __construct(protected ParameterBagInterface $parameters,protected ChartBuilderInterface $chartBuilder)
    {
        $this->nbErrorLogs = 0;
        $this->logs = array();
        $this->siteIds = array();
        $this->site= $this->parameters->Get("aldaflux_matomo.site");
        $this->tokenAuth= $this->parameters->Get("aldaflux_matomo.token_auth");
        $this->backgroundColor= "rgb(75, 111, 145)";
    } 
    
    
    
    public function getLogs() 
    {
        return($this->logs);
    }
    public function getNbLogs() 
    {
        return(count($this->logs));
    }
    
    public function getNbErrorLogs() 
    {
        return($this->nbErrorLogs);
    }
    
    public function getSiteId() 
    {
        return($this->siteId);
    }
    
    
    public function setSiteId($siteId) 
    {
        $this->siteId=$siteId;
    }
    
    public function getSiteIds() 
    {
        return($this->siteIds);
    }
    
    public function setSiteIds($siteIds) 
    {
        $this->siteIds=$siteIds;
    }
    
    
    public function addSiteId($siteId,$title) 
    {
        $this->siteIds[$siteId]=$title;
    }
    
    
    public function getBackgroudColor() 
    {
        return($this->backgroundColor);
    }
    
    public function setBackgroundColor($backgroundColor) 
    {
        $this->backgroundColor=$backgroundColor;
    }
    
    
    public function getApi($args) 
    {
            
            $url = $this->site;
            $url .= "?module=API&";
            $url .= $args;
            $url .= "&format=json";
            $url .= "&token_auth=".urlencode((string) $this->tokenAuth);
          
            $start = microtime(true);
            $status = 0;
            $fetched = false;
            // Les en-têtes sont lus via le flux : fonctionne sur toutes les versions de PHP,
            // sans la variable $http_response_header dépréciée en PHP 8.5.
            $stream = @fopen($url, 'r', false, stream_context_create(['http' => ['ignore_errors' => true]]));
            if ($stream !== false) {
                foreach (stream_get_meta_data($stream)['wrapper_data'] ?? [] as $header) {
                    // En cas de redirection, le dernier statut est celui de la réponse finale.
                    if (preg_match('#^HTTP/[\d.]+ (\d+)#', $header, $matches)) {
                        $status = (int) $matches[1];
                    }
                }
                if ($status === 200) {
                    $fetched = stream_get_contents($stream);
                }
                fclose($stream);
            }
            $duration = microtime(true) - $start;
            
            $success = $status === 200;
            
            $this->logs[] = [
                'url' => preg_replace('/(&token_auth=)[^&]*/', '$1***', $url),
                'status' => $status,
                'duration' => $duration,
                'success' => $success,
            ];
            
            if (!$success) {
                $this->nbErrorLogs++;
            }
            
            $results=json_decode((string) $fetched);
            return($results);
        
    }

    
    public function getChartsBarStats() 
    {
        $charts=array();
        $charts[]=$this->getChartBarStatsDay();
        $charts[]=$this->getChartBarStatsMonth();
        $charts[]=$this->getChartBarStatsYear();
        return($charts);
    }
    
    public function getChartBarStatsDay() 
    {
        $args="method=VisitsSummary.getVisits&idSite=".$this->siteId."&period=day&date=last30";
        return($this->getChartBar($args, $title="Nombre de visites quotidiennes"));
    }
    
    public function getChartBarStatsMonth() 
    {
        $args="method=VisitsSummary.getVisits&idSite=".$this->siteId."&period=month&date=last12";
        return($this->getChartBar($args, $title="Nombre de visites mensuelles"));
    }
    
    public function getChartBarStatsYear() 
    {
        $args="method=VisitsSummary.getVisits&idSite=".$this->siteId."&period=year&date=last5";
        return($this->getChartBar($args, $title="Nombre de visites annuelles"));
    }
    
    
    public function getChartBarMultiSiteStatsDay() 
    {
        $args="period=day&date=last30";
        return($this->getChartBarMultisite($args, $title="Nombre de visites quotidiennes"));
    }
    
    public function getChartBarMultiSiteStatsMonth() 
    {
        $args="period=month&date=last12";
        return($this->getChartBarMultisite($args, $title="Nombre de visites mensuelles"));
    }
    
    public function getChartBarMultiSiteStatsYear() 
    {
        $args="period=year&date=last6";
        return($this->getChartBarMultisite($args, $title="Nombre de visites annuelles"));
    }
    
    
    
    
    function defaultColors()
    {
        $graph_colors_default=['#e6194b', '#3cb44b', '#ffe119', '#0082c8',  '#f58231', '#911eb4', '#46f0f0', '#f032e6', '#d2f53c', '#fabebe','#008080','#e6beff','#aa6e28','#06be5f','#7afe08', '#203216','#f0c2d6','#e6194b', '#3cb44b', '#ffe119', '#0082c8', '#f58231', '#f58231', '#911eb4', '#46f0f0', '#f032e6', '#d2f53c', '#fabebe','#008080','#e6beff','#aa6e28','#06be5f','#7afe08', '#203216','#f0c2d6'];
        return($graph_colors_default);
    }
      
    public function getChartBarMultisite($period="period=day&date=last15") 
    {
        $colors=$this->defaultColors();
        $datasets=array();
        $data=array();
        $labels=array();
        
        $i=0;
        foreach ($this->siteIds as $siteId=>$title)
        {
            $i++;
            $args="method=VisitsSummary.getVisits&idSite=".$siteId."&".$period;
            $data=$this->getApi($args);
            $values=array();
            foreach ($data as $key => $value) {
                $values[]=$value;
            }
             $datasets[]=[
                        'label' => $title,
                        'backgroundColor' => $colors[$i],
                        'data' => $values,
                    ];
        }
        foreach ($data as $key => $value)
        {
            $labels[]=$key;
        }
        $chart = $this->chartBuilder->createChart(Chart::TYPE_BAR);
            $chart->setData([
                'labels' => $labels,
                'datasets' => $datasets,
            ]);
            
            $chart->setOptions([
                'scales' => [
                    'x' => ['stacked' => true],
                    'y' => ['stacked' => true],
                ],
            ]);
                        

            return($chart);
    }
    
    
    
    
    public function getChartBarMultisites() 
    {

      $charts = New ArrayCollection();
      $charts->add($this->getChartBarMultiSiteStatsDay());
      $charts->add($this->getChartBarMultiSiteStatsMonth());
      $charts->add($this->getChartBarMultiSiteStatsYear());
      return($charts);
    }
    
    
    
    public function getChartBar($args, $title="Stats") 
    {
            $results=$this->getApi($args);
            $labels=array();
            $values=array();
            foreach ($results as $key =>  $result)
            {
                $labels[]=$key;
                $values[]=$result;
            }

            $chart = $this->chartBuilder->createChart(Chart::TYPE_BAR);
            $chart->setData([
                'labels' => $labels,
                'datasets' => [
                    [
                        'label' => $title,
                        'backgroundColor' => $this->getBackgroudColor(),
                        'data' => $values,
                    ] 
                ],
            ]);
            
            $chart->setOptions([
                'scales' => [
                    'x' => ['stacked' => true],
                    'y' => ['stacked' => true],
                ],
            ]);
            return($chart);
        
    }
    
    
    
   
    
    
}
