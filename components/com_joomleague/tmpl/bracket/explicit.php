<?php
declare(strict_types=1);
defined('_JEXEC') or die;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
$escape=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$definition=$bracket['definition'];
$presentation=$bracket['presentation'];
$link=static fn(int $id)=>Route::_('index.php?option=com_joomleague&view=bracket&project_id='.(int)$bracket['project']->id.'&stage_id='.(int)$bracket['stage']->id.'&bracket_id='.$id,false);
?>
<section class="com-joomleague-bracket" data-jl-explicit-bracket="<?php echo (int)$definition->id; ?>">
<h1><?php echo $escape($definition->name ?: Text::_('COM_JOOMLEAGUE_BRACKET_VIEW_TITLE')); ?></h1>
<p class="h4"><?php echo $escape($bracket['project']->name); ?></p>
<nav class="nav nav-pills mb-3" aria-label="<?php echo $escape(Text::_('COM_JOOMLEAGUE_BRACKET_VIEW_TITLE')); ?>">
<?php foreach($bracket['available_brackets'] as $available): ?><a class="nav-link<?php echo (int)$available->id===(int)$definition->id?' active':''; ?>" href="<?php echo $escape($link((int)$available->id)); ?>"><?php echo $escape($available->name ?: '#'.$available->id); ?></a><?php endforeach; ?>
</nav>
<?php if($bracket['trophy']!==''): ?><img src="<?php echo $escape($bracket['trophy']); ?>" alt="<?php echo $escape($definition->name); ?>" style="max-width:100%;max-height:120px;object-fit:contain" loading="lazy"><?php endif; ?>
<?php if($bracket['levels']===[]): ?><p class="alert alert-info"><?php echo $escape(Text::_('COM_JOOMLEAGUE_BRACKET_VIEW_EMPTY')); ?></p><?php endif; ?>
<style>
.jl-explicit-scroll{overflow-x:auto;max-width:100%;padding:8px 0 20px}
.jl-explicit-columns{position:relative;display:flex;gap:32px;align-items:stretch;width:max-content}
.jl-explicit-lines{position:absolute;inset:0;pointer-events:none;overflow:visible}
.jl-explicit-columns.is-mirrored{flex-direction:row-reverse}
.jl-explicit-column{width:280px;flex:0 0 280px;display:flex;flex-direction:column;justify-content:space-around;gap:20px}
.jl-explicit-node{border:1px solid var(--bs-border-color,#ccc);border-radius:8px;padding:16px;background:var(--bs-body-bg,#fff);color:var(--bs-body-color,#212529);overflow-wrap:anywhere}
.jl-explicit-node:target{outline:2px solid var(--bs-primary,#0756a5)}
.jl-explicit-node header{font-weight:600;margin-bottom:8px}.jl-explicit-node p{margin:8px 0}
.jl-explicit-match{display:block;margin-top:8px;border-top:1px solid var(--bs-border-color,#ccc);padding-top:8px}
</style>
<div class="jl-explicit-scroll" tabindex="0" role="region" aria-label="<?php echo $escape(Text::_('COM_JOOMLEAGUE_BRACKET_VIEW_TITLE')); ?>">
<div class="jl-explicit-columns<?php echo (int)$definition->mirror===1?' is-mirrored':''; ?>">
<?php $column=0; foreach($bracket['levels'] as $nodes): $firstLevel=$column===0; $header=$bracket['level_headers'][$column]??null; $column++; ?><div class="jl-explicit-column">
<?php if($header!==null): ?><div class="jl-explicit-header text-center fw-semibold" data-jl-bracket-level-header><?php echo $escape($header['name']); ?><?php if($header['dates']!==''): ?><br><small data-jl-bracket-level-dates><?php echo $escape($header['dates']); ?></small><?php endif; ?></div><?php endif; ?>
<?php foreach($nodes as $node): ?><article class="jl-explicit-node" id="bracket-node-<?php echo (int)$node->id; ?>" data-node="<?php echo (int)$node->id; ?>" data-position="<?php echo (int)$node->position; ?>" data-parent="<?php echo (int)($node->parent_id??0); ?>">
<header><?php echo $node->name===null ? $escape(Text::_('COM_JOOMLEAGUE_BRACKET_PARTICIPANT_PENDING')) : $presentation->icon((int)$node->entry_id,$firstLevel).$escape($presentation->name((int)$node->entry_id,(string)$node->name,$firstLevel)); ?></header>
<?php if($node->title!==''): ?><p><?php echo $escape($node->title); ?></p><?php endif; ?>
<?php if($node->content!==''): ?><p><?php echo $escape($node->content); ?></p><?php endif; ?>
<?php if((int)$node->bestof>0): ?><small><?php echo $escape(Text::sprintf('COM_JOOMLEAGUE_BRACKET_BEST_OF',(int)$node->bestof)); ?></small><?php endif; ?>
<?php foreach(['is_lock'=>'LOCKED','is_ready'=>'READY'] as $flag=>$label): if((int)$node->$flag===1): ?> <span class="badge bg-secondary"><?php echo $escape(Text::_('COM_JOOMLEAGUE_BRACKET_'.$label)); ?></span><?php endif; endforeach; ?>
<?php foreach($node->matches as $item): ?>
<a class="jl-explicit-match" data-match="<?php echo (int)$item['id']; ?>" href="<?php echo $escape(Route::_('index.php?option=com_joomleague&view=eventreport&event_id='.(int)$item['id'],false)); ?>">
<?php $participants=[]; foreach($item['participants'] as $participant){$score=$participant['score'];if($score!==null&&is_numeric($score))$score=\Joomleague\Component\Joomleague\Domain\Service\DecimalDisplayFormatter::format((string)$score);$participants[]=$participant['name'].($score===null?'':' '.$score);} echo $escape(implode(' / ',$participants)); ?>
</a><?php endforeach; ?>
<?php if($node->parent_id!==null&&isset($bracket['nodes'][$node->parent_id])): ?><a class="d-block mt-2" data-feeds="<?php echo (int)$node->parent_id; ?>" href="#bracket-node-<?php echo (int)$node->parent_id; ?>"><?php echo $escape(Text::_('COM_JOOMLEAGUE_BRACKET_NEXT_NODE')); ?> &rarr;</a><?php endif; ?>
</article><?php endforeach; ?></div><?php endforeach; ?>
</div></div>
<script>
(() => {
 const chart=document.querySelector('[data-jl-explicit-bracket] .jl-explicit-columns');
 if(!chart)return;
 const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');
 svg.classList.add('jl-explicit-lines');svg.setAttribute('aria-hidden','true');chart.prepend(svg);
 const draw=()=>{
  const origin=chart.getBoundingClientRect();
  svg.replaceChildren();svg.setAttribute('width',origin.width);svg.setAttribute('height',origin.height);
  for(const node of chart.querySelectorAll('[data-node]')){
   const parent=document.getElementById('bracket-node-'+node.dataset.parent);
   if(!parent||!chart.contains(parent))continue;
   const a=node.getBoundingClientRect(),b=parent.getBoundingClientRect(),forward=b.left>a.left;
   const x1=(forward?a.right:a.left)-origin.left,x2=(forward?b.left:b.right)-origin.left;
   const y1=a.top+a.height/2-origin.top,y2=b.top+b.height/2-origin.top,mid=(x1+x2)/2;
   const path=document.createElementNS(ns,'path');path.setAttribute('d',`M ${x1} ${y1} H ${mid} V ${y2} H ${x2}`);
   path.setAttribute('fill','none');path.setAttribute('stroke','var(--bs-border-color, #888)');path.setAttribute('stroke-width','2');svg.append(path);
  }
 };
 draw();if(window.ResizeObserver)new ResizeObserver(draw).observe(chart);
 document.fonts?.ready.then(draw);
})();
</script>
</section>
