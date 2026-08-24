<?php

namespace Lumia\View;

/**
 * 模板编译器：把 .blade.php 模板翻译成原生 PHP。
 *
 * 支持：{{ }} {!! !!} {{-- --}}
 *       @extends @section @endsection @yield @include @stack @push
 *       @if @elseif @else @endif @unless @isset @empty
 *       @foreach @forelse @for @while @php
 *       @csrf @method @auth @guest @error @json @dump
 */
class Compiler
{
    /** @var string[] 编译期间被保护起来的原样片段 */
    protected $verbatim = [];

    public function compile(string $template): string
    {
        $this->verbatim = [];

        $result = $this->compileComments($template);
        $result = $this->storeVerbatim($result);
        $result = $this->compilePhpBlocks($result);
        $result = $this->compileStatements($result);
        $result = $this->compileEchos($result);

        return $this->restoreVerbatim($result);
    }

    /**
     * 保护不该被 PHP 处理的片段：
     *   @{{ x }}                    —— 交给前端框架的插值
     *   @verbatim ... @endverbatim  —— 整段原样输出
     */
    protected function storeVerbatim(string $value): string
    {
        $value = preg_replace_callback('/@verbatim(.*?)@endverbatim/s', function ($matches) {
            return $this->placeholder($matches[1]);
        }, $value);

        return preg_replace_callback('/@(\{\{.*?\}\})/s', function ($matches) {
            return $this->placeholder($matches[1]);
        }, $value);
    }

    protected function placeholder(string $content): string
    {
        $this->verbatim[] = $content;

        return '###LUMIA_VERBATIM_'.(count($this->verbatim) - 1).'###';
    }

    protected function restoreVerbatim(string $value): string
    {
        foreach ($this->verbatim as $index => $content) {
            $value = str_replace('###LUMIA_VERBATIM_'.$index.'###', $content, $value);
        }

        return $value;
    }

    /**
     * {{-- 注释 --}} 直接删除
     */
    protected function compileComments(string $value): string
    {
        return preg_replace('/\{\{--(.*?)--\}\}/s', '', $value);
    }

    /**
     * @php ... @endphp 原样输出为 PHP 块
     */
    protected function compilePhpBlocks(string $value): string
    {
        return preg_replace_callback('/@php(.*?)@endphp/s', function ($matches) {
            return '<?php'.$matches[1].'?>';
        }, $value);
    }

    /**
     * {{ $x }} 自动转义；{!! $x !!} 原样输出
     */
    protected function compileEchos(string $value): string
    {
        // 先处理原样输出，避免被转义规则吃掉
        $value = preg_replace_callback('/\{!!\s*(.+?)\s*!!\}/s', function ($matches) {
            return '<?php echo '.$matches[1].'; ?>';
        }, $value);

        return preg_replace_callback('/\{\{\s*(.+?)\s*\}\}/s', function ($matches) {
            return '<?php echo e('.$matches[1].'); ?>';
        }, $value);
    }

    /**
     * 编译 @xxx 指令
     */
    protected function compileStatements(string $value): string
    {
        return preg_replace_callback(
            '/\B@(@?\w+)([ \t]*)(\( ( (?>[^()]+) | (?3) )* \))?/x',
            function ($matches) {
                $directive = $matches[1];
                $expression = $matches[3] ?? '';

                // @@if 转义为字面量 @if
                if (strpos($directive, '@') === 0) {
                    return substr($matches[0], 1);
                }

                $method = 'compile'.ucfirst($directive);

                if (method_exists($this, $method)) {
                    return $this->{$method}($expression);
                }

                return $matches[0];
            },
            $value
        );
    }

    /**
     * 去掉表达式最外层括号
     */
    protected function strip(string $expression): string
    {
        $expression = trim($expression);

        if (strlen($expression) >= 2 && $expression[0] === '(') {
            $expression = substr($expression, 1, -1);
        }

        return trim($expression);
    }

    /* ------------------------- 条件与循环 ------------------------- */

    protected function compileIf(string $expression): string
    {
        return '<?php if('.$this->strip($expression).'): ?>';
    }

    protected function compileElseif(string $expression): string
    {
        return '<?php elseif('.$this->strip($expression).'): ?>';
    }

    protected function compileElse(string $expression): string
    {
        return '<?php else: ?>';
    }

    protected function compileEndif(string $expression): string
    {
        return '<?php endif; ?>';
    }

    protected function compileUnless(string $expression): string
    {
        return '<?php if(! ('.$this->strip($expression).')): ?>';
    }

    protected function compileEndunless(string $expression): string
    {
        return '<?php endif; ?>';
    }

    protected function compileIsset(string $expression): string
    {
        return '<?php if(isset('.$this->strip($expression).')): ?>';
    }

    protected function compileEndisset(string $expression): string
    {
        return '<?php endif; ?>';
    }

    protected function compileEmpty(string $expression): string
    {
        // @empty 在 @forelse 中无参数使用
        if ($this->strip($expression) === '') {
            return '<?php endforeach; if($__empty): ?>';
        }

        return '<?php if(empty('.$this->strip($expression).')): ?>';
    }

    protected function compileEndempty(string $expression): string
    {
        return '<?php endif; ?>';
    }

    protected function compileForeach(string $expression): string
    {
        return '<?php foreach('.$this->strip($expression).'): ?>';
    }

    protected function compileEndforeach(string $expression): string
    {
        return '<?php endforeach; ?>';
    }

    protected function compileForelse(string $expression): string
    {
        return '<?php $__empty = true; foreach('.$this->strip($expression).'): $__empty = false; ?>';
    }

    protected function compileEndforelse(string $expression): string
    {
        return '<?php endif; ?>';
    }

    protected function compileFor(string $expression): string
    {
        return '<?php for('.$this->strip($expression).'): ?>';
    }

    protected function compileEndfor(string $expression): string
    {
        return '<?php endfor; ?>';
    }

    protected function compileWhile(string $expression): string
    {
        return '<?php while('.$this->strip($expression).'): ?>';
    }

    protected function compileEndwhile(string $expression): string
    {
        return '<?php endwhile; ?>';
    }

    protected function compileContinue(string $expression): string
    {
        $condition = $this->strip($expression);

        return $condition === '' ? '<?php continue; ?>' : '<?php if('.$condition.') continue; ?>';
    }

    protected function compileBreak(string $expression): string
    {
        $condition = $this->strip($expression);

        return $condition === '' ? '<?php break; ?>' : '<?php if('.$condition.') break; ?>';
    }

    /* ------------------------- 模板继承 ------------------------- */

    protected function compileExtends(string $expression): string
    {
        return '<?php $__view->extend('.$this->strip($expression).'); ?>';
    }

    protected function compileSection(string $expression): string
    {
        return '<?php $__view->startSection('.$this->strip($expression).'); ?>';
    }

    protected function compileEndsection(string $expression): string
    {
        return '<?php $__view->stopSection(); ?>';
    }

    protected function compileShow(string $expression): string
    {
        return '<?php echo $__view->yieldSection(); ?>';
    }

    protected function compileYield(string $expression): string
    {
        return '<?php echo $__view->yieldContent('.$this->strip($expression).'); ?>';
    }

    protected function compileParent(string $expression): string
    {
        return '<?php echo $__view->parentPlaceholder(); ?>';
    }

    protected function compileInclude(string $expression): string
    {
        return '<?php echo $__view->renderPartial('.$this->strip($expression).', get_defined_vars()); ?>';
    }

    protected function compilePush(string $expression): string
    {
        return '<?php $__view->startPush('.$this->strip($expression).'); ?>';
    }

    protected function compileEndpush(string $expression): string
    {
        return '<?php $__view->stopPush(); ?>';
    }

    protected function compileStack(string $expression): string
    {
        return '<?php echo $__view->yieldStack('.$this->strip($expression).'); ?>';
    }

    /* ------------------------- 表单与认证 ------------------------- */

    protected function compileCsrf(string $expression): string
    {
        return '<input type="hidden" name="_token" value="<?php echo e(csrf_token()); ?>">';
    }

    protected function compileMethod(string $expression): string
    {
        return '<input type="hidden" name="_method" value="<?php echo e('.$this->strip($expression).'); ?>">';
    }

    protected function compileAuth(string $expression): string
    {
        return '<?php if(auth()->check()): ?>';
    }

    protected function compileEndauth(string $expression): string
    {
        return '<?php endif; ?>';
    }

    protected function compileGuest(string $expression): string
    {
        return '<?php if(auth()->guest()): ?>';
    }

    protected function compileEndguest(string $expression): string
    {
        return '<?php endif; ?>';
    }

    /**
     * @error('email') {{ $message }} @enderror
     */
    protected function compileError(string $expression): string
    {
        $field = $this->strip($expression);

        return '<?php $__errors = session()->errors(); if(isset($__errors['.$field.'])): '
            .'$message = is_array($__errors['.$field.']) ? $__errors['.$field.'][0] : $__errors['.$field.']; ?>';
    }

    protected function compileEnderror(string $expression): string
    {
        return '<?php unset($message); endif; ?>';
    }

    protected function compileOld(string $expression): string
    {
        return '<?php echo e(old('.$this->strip($expression).')); ?>';
    }

    protected function compileJson(string $expression): string
    {
        return '<?php echo json_encode('.$this->strip($expression)
            .', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>';
    }

    protected function compileDump(string $expression): string
    {
        return '<?php echo "<pre>"; var_dump('.$this->strip($expression).'); echo "</pre>"; ?>';
    }
}
