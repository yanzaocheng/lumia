/**
 * Lumia.js —— 一个渐进式的响应式视图层框架（Vue 风格）
 *
 * 包含三部分：
 *   1. 响应式系统：Proxy 依赖收集 + 微任务批量更新
 *   2. 模板编译器：解析 DOM 上的指令，把表达式绑定成 effect
 *   3. 应用与组件：createApp / component / 生命周期
 *
 * 支持的指令：
 *   v-model（含 .lazy .number .trim）  v-if / v-else-if / v-else
 *   v-for（(item, index) in list）      v-show  v-bind(:)  v-on(@)
 *   v-html  v-text  v-cloak  ref        {{ 插值 }}
 *
 * 事件修饰符：.prevent .stop .once .self .enter .esc .tab
 */
(function (global) {
  'use strict';

  /* ================================================================== */
  /* 1. 响应式系统                                                       */
  /* ================================================================== */

  /** 当前正在收集依赖的副作用函数 */
  let activeEffect = null;

  /** effect 栈，支持嵌套 effect（如组件嵌套渲染） */
  const effectStack = [];

  /** 原始对象 -> Map<key, Set<effect>> */
  const targetMap = new WeakMap();

  /** 原始对象 -> 代理对象，避免重复代理 */
  const proxyMap = new WeakMap();

  /** 代理对象 -> 原始对象 */
  const rawMap = new WeakMap();

  const ARRAY_MUTATORS = ['push', 'pop', 'shift', 'unshift', 'splice', 'sort', 'reverse'];

  /** 代表「遍历这个对象的键」的依赖，新增/删除属性时触发 */
  const ITERATE_KEY = Symbol('iterate');

  function isObject(value) {
    return value !== null && typeof value === 'object';
  }

  /**
   * 把对象转成响应式代理。
   */
  function reactive(target) {
    if (!isObject(target)) return target;
    if (rawMap.has(target)) return target;          // 已经是代理
    if (proxyMap.has(target)) return proxyMap.get(target);

    const proxy = new Proxy(target, {
      get(obj, key, receiver) {
        const value = Reflect.get(obj, key, receiver);

        // 数组变更方法：调用后统一触发一次更新
        if (Array.isArray(obj) && ARRAY_MUTATORS.indexOf(key) !== -1) {
          return function (...args) {
            const result = Array.prototype[key].apply(obj, args);
            trigger(obj, 'length');
            return result;
          };
        }

        track(obj, key);

        // 深层响应式：按需转换，避免一次性递归整棵树
        return isObject(value) ? reactive(value) : value;
      },

      set(obj, key, value, receiver) {
        const old = obj[key];
        const hadKey = Array.isArray(obj) ? Number(key) < obj.length : Object.prototype.hasOwnProperty.call(obj, key);
        const result = Reflect.set(obj, key, toRaw(value), receiver);

        if (!hadKey || !Object.is(old, value)) {
          trigger(obj, key);

          // 新增属性会改变 Object.keys / v-for 的结果
          if (!hadKey) trigger(obj, Array.isArray(obj) ? 'length' : ITERATE_KEY);
        }

        return result;
      },

      deleteProperty(obj, key) {
        const had = Object.prototype.hasOwnProperty.call(obj, key);
        const result = Reflect.deleteProperty(obj, key);

        if (had && result) {
          trigger(obj, key);
          trigger(obj, ITERATE_KEY);
        }

        return result;
      },

      /** Object.keys / for...in：依赖「键集合」本身 */
      ownKeys(obj) {
        track(obj, Array.isArray(obj) ? 'length' : ITERATE_KEY);

        return Reflect.ownKeys(obj);
      },

      has(obj, key) {
        track(obj, key);

        return Reflect.has(obj, key);
      },
    });

    proxyMap.set(target, proxy);
    rawMap.set(proxy, target);

    return proxy;
  }

  function toRaw(value) {
    return rawMap.get(value) || value;
  }

  /** 依赖收集 */
  function track(target, key) {
    if (!activeEffect) return;

    let depsMap = targetMap.get(target);
    if (!depsMap) targetMap.set(target, (depsMap = new Map()));

    let deps = depsMap.get(key);
    if (!deps) depsMap.set(key, (deps = new Set()));

    deps.add(activeEffect);
    activeEffect.deps.push(deps);
  }

  /** 触发更新 */
  function trigger(target, key) {
    const depsMap = targetMap.get(target);
    if (!depsMap) return;

    const effects = new Set();
    const collect = (deps) => deps && deps.forEach((fn) => { if (fn !== activeEffect) effects.add(fn); });

    collect(depsMap.get(key));

    effects.forEach((fn) => {
      if (fn.scheduler) fn.scheduler();
      else fn();
    });
  }

  /** 清除 effect 的旧依赖，避免分支切换后的失效依赖累积 */
  function cleanup(effectFn) {
    effectFn.deps.forEach((deps) => deps.delete(effectFn));
    effectFn.deps.length = 0;
  }

  /**
   * 创建副作用函数：运行时自动收集依赖，依赖变化时重新运行。
   */
  function effect(fn, options = {}) {
    const effectFn = function () {
      if (effectFn.disposed) return undefined;

      cleanup(effectFn);

      activeEffect = effectFn;
      effectStack.push(effectFn);

      try {
        return fn();
      } finally {
        effectStack.pop();
        activeEffect = effectStack[effectStack.length - 1] || null;
      }
    };

    effectFn.deps = [];
    effectFn.disposed = false;
    effectFn.scheduler = options.scheduler;
    effectFn.stop = function () {
      cleanup(effectFn);
      effectFn.disposed = true;
    };

    if (!options.lazy) effectFn();

    return effectFn;
  }

  /* -------------------- 调度：同一 tick 内合并更新 -------------------- */

  const queue = new Set();
  let flushing = false;
  const resolvedPromise = Promise.resolve();

  function queueJob(job) {
    queue.add(job);

    if (!flushing) {
      flushing = true;
      resolvedPromise.then(flushJobs);
    }
  }

  function flushJobs() {
    const jobs = Array.from(queue);
    queue.clear();
    flushing = false;

    jobs.forEach((job) => job());
  }

  /**
   * 等待 DOM 更新完成。
   *
   * 无论有没有回调，返回的 Promise 都保证在待处理的更新 flush 之后才 resolve。
   */
  function nextTick(fn) {
    const pending = resolvedPromise.then(flushJobs);

    return fn ? pending.then(fn) : pending;
  }

  /* -------------------- computed / watch -------------------- */

  function computed(getter) {
    let value;
    let dirty = true;

    const runner = effect(getter, {
      lazy: true,
      scheduler() {
        if (!dirty) {
          dirty = true;
          // 通知依赖此 computed 的 effect
          trigger(box, 'value');
        }
      },
    });

    const box = {
      get value() {
        if (dirty) {
          value = runner();
          dirty = false;
        }
        track(box, 'value');
        return value;
      },
    };

    return box;
  }

  /**
   * 侦听数据变化。
   *
   * @param {Function} source 返回被侦听值的函数
   * @param {Function} callback (newValue, oldValue)
   */
  function watch(source, callback, options = {}) {
    let oldValue;

    const runner = effect(() => traverse(source()), {
      lazy: true,
      scheduler() {
        const newValue = runner();
        if (!Object.is(newValue, oldValue)) {
          callback(newValue, oldValue);
          oldValue = newValue;
        }
      },
    });

    oldValue = runner();

    if (options.immediate) callback(oldValue, undefined);

    return () => runner.stop();
  }

  /** 深度访问，触发嵌套属性的依赖收集 */
  function traverse(value, seen = new Set()) {
    if (!isObject(value) || seen.has(value)) return value;

    seen.add(value);

    Object.keys(value).forEach((key) => traverse(value[key], seen));

    return value;
  }

  /* ================================================================== */
  /* 2. 表达式求值                                                       */
  /* ================================================================== */

  const expressionCache = new Map();

  /**
   * 把模板表达式编译成取值函数，作用域链由 with 提供。
   */
  function compileExpression(expression) {
    if (expressionCache.has(expression)) return expressionCache.get(expression);

    let fn;

    try {
      // eslint-disable-next-line no-new-func
      fn = new Function('$scope', '$event', 'with($scope){return (' + expression + ')}');
    } catch (e) {
      console.error('[Lumia] 表达式编译失败: ' + expression, e);
      fn = () => undefined;
    }

    expressionCache.set(expression, fn);

    return fn;
  }

  /**
   * 语句执行（用于 @click="count++" 这类带副作用的写法）。
   */
  function compileStatement(statement) {
    const key = 'stmt:' + statement;

    if (expressionCache.has(key)) return expressionCache.get(key);

    let fn;

    try {
      // eslint-disable-next-line no-new-func
      fn = new Function('$scope', '$event', 'with($scope){' + statement + '}');
    } catch (e) {
      console.error('[Lumia] 语句编译失败: ' + statement, e);
      fn = () => undefined;
    }

    expressionCache.set(key, fn);

    return fn;
  }

  function evaluate(expression, scope, event) {
    try {
      return compileExpression(expression)(scope, event);
    } catch (e) {
      if (e instanceof ReferenceError) return undefined;
      console.error('[Lumia] 表达式求值出错: ' + expression, e);
      return undefined;
    }
  }

  /* ================================================================== */
  /* 3. 编译器：把 DOM 上的指令绑定到响应式数据                            */
  /* ================================================================== */

  const DIRECTIVE_RE = /^(v-|:|@|#)/;

  class Compiler {
    constructor(app) {
      this.app = app;
      this.effects = [];
      /** 当前正在收集 effect 的分组（v-if / v-for 子树用于重建时回收） */
      this.effectGroup = null;
    }

    /** 注册 effect，卸载时统一停止 */
    watchEffect(fn) {
      const runner = effect(fn, { scheduler: () => queueJob(runner) });

      if (this.effectGroup) this.effectGroup.push(runner);
      else this.effects.push(runner);

      return runner;
    }

    /**
     * 在独立分组中编译子树，返回该子树产生的 effect 列表。
     * v-if 切换分支、v-for 重建列表时用它回收上一批 effect。
     */
    compileInGroup(node, scope) {
      const previous = this.effectGroup;
      const group = [];

      this.effectGroup = group;

      try {
        this.compile(node, scope);
      } finally {
        this.effectGroup = previous;
      }

      return group;
    }

    /**
     * 编译一个节点及其子树。
     */
    compile(node, scope) {
      // v-else / v-else-if 的节点已被相邻的 v-if 收走，父级遍历时必须跳过，
      // 否则会被当作普通元素再编译一次，污染分支模板。
      if (node.__lumiaSkip) return;

      if (node.nodeType === 3) {
        this.compileText(node, scope);
        return;
      }

      if (node.nodeType !== 1) return;

      // v-for 会接管节点自身，必须最先处理
      if (node.hasAttribute && node.hasAttribute('v-for')) {
        this.compileFor(node, scope);
        return;
      }

      if (node.hasAttribute && node.hasAttribute('v-if')) {
        this.compileIf(node, scope);
        return;
      }

      // 组件
      const tag = node.tagName.toLowerCase();

      if (this.app.components[tag]) {
        this.mountComponent(node, tag, scope);
        return;
      }

      this.compileElement(node, scope);

      // v-html / v-text / v-pre 已经接管了内容，不再递归
      if (node.hasAttribute('v-html') || node.hasAttribute('v-text')) return;

      Array.from(node.childNodes).forEach((child) => this.compile(child, scope));
    }

    /** 文本插值 {{ }} */
    compileText(node, scope) {
      const raw = node.textContent;

      if (raw.indexOf('{{') === -1) return;

      const segments = raw.split(/(\{\{[^}]*\}\})/g);

      this.watchEffect(() => {
        node.textContent = segments
          .map((segment) => {
            const matched = segment.match(/^\{\{([^}]*)\}\}$/);

            if (!matched) return segment;

            const value = evaluate(matched[1].trim(), scope);

            return value === undefined || value === null ? '' : String(value);
          })
          .join('');
      });
    }

    /** 元素上的各类指令 */
    compileElement(node, scope) {
      // 复制一份，处理过程中会移除属性
      const attributes = Array.from(node.attributes);

      attributes.forEach((attribute) => {
        const name = attribute.name;
        const value = attribute.value;

        if (!DIRECTIVE_RE.test(name)) return;

        node.removeAttribute(name);

        // :prop / v-bind:prop
        if (name[0] === ':' || name.indexOf('v-bind:') === 0) {
          const target = name[0] === ':' ? name.slice(1) : name.slice(7);
          this.bindAttribute(node, target, value, scope);
          return;
        }

        // @event / v-on:event
        if (name[0] === '@' || name.indexOf('v-on:') === 0) {
          const raw = name[0] === '@' ? name.slice(1) : name.slice(5);
          this.bindEvent(node, raw, value, scope);
          return;
        }

        // v-model 及其修饰符组合，如 v-model.trim.lazy
        if (name === 'v-model' || name.indexOf('v-model.') === 0) {
          this.bindModel(node, value, scope, name.split('.').slice(1));
          return;
        }

        switch (name) {
          case 'v-show':
            this.bindShow(node, value, scope);
            break;
          case 'v-text':
            this.watchEffect(() => {
              const result = evaluate(value, scope);
              node.textContent = result === undefined || result === null ? '' : String(result);
            });
            break;
          case 'v-html':
            this.watchEffect(() => { node.innerHTML = evaluate(value, scope) || ''; });
            break;
          case 'v-cloak':
            break;
          case 'v-ref':
            scope.$refs[value] = node;
            break;
          default:
            console.warn('[Lumia] 未知指令: ' + name);
        }
      });

      // ref="name"
      if (node.hasAttribute('ref')) {
        scope.$refs[node.getAttribute('ref')] = node;
      }
    }

    /** :class / :style / 普通属性 */
    bindAttribute(node, name, expression, scope) {
      this.watchEffect(() => {
        const value = evaluate(expression, scope);

        if (name === 'class') {
          // 保留模板里静态写的 class
          if (node.__staticClass === undefined) {
            node.__staticClass = node.getAttribute('class') || '';
          }

          const dynamic = normalizeClass(value);
          const merged = (node.__staticClass + ' ' + dynamic).trim();

          if (merged) node.setAttribute('class', merged);
          else node.removeAttribute('class');

          return;
        }

        if (name === 'style') {
          if (isObject(value)) {
            Object.keys(value).forEach((key) => {
              node.style.setProperty(hyphenate(key), value[key]);
            });
          } else if (typeof value === 'string') {
            node.setAttribute('style', value);
          }

          return;
        }

        // 表单元素的 value 走 property，避免与用户输入冲突
        if (name === 'value' && 'value' in node) {
          if (node.value !== value) node.value = value === undefined || value === null ? '' : value;
          return;
        }

        if (value === false || value === null || value === undefined) {
          node.removeAttribute(name);
        } else if (value === true) {
          node.setAttribute(name, '');
        } else {
          node.setAttribute(name, value);
        }
      });
    }

    /** 事件绑定（含修饰符） */
    bindEvent(node, raw, expression, scope) {
      const parts = raw.split('.');
      const eventName = parts[0];
      const modifiers = parts.slice(1);

      const keyAliases = { enter: 'Enter', esc: 'Escape', tab: 'Tab', space: ' ', up: 'ArrowUp', down: 'ArrowDown' };

      const handler = (event) => {
        if (modifiers.indexOf('self') !== -1 && event.target !== node) return;

        // 按键修饰符
        const keyModifier = modifiers.find((modifier) => keyAliases[modifier]);
        if (keyModifier && event.key !== keyAliases[keyModifier]) return;

        if (modifiers.indexOf('prevent') !== -1) event.preventDefault();
        if (modifiers.indexOf('stop') !== -1) event.stopPropagation();

        // 表达式是方法名 / 方法调用 / 任意语句
        const trimmed = expression.trim();

        if (/^[\w.$[\]]+$/.test(trimmed)) {
          const method = evaluate(trimmed, scope);
          if (typeof method === 'function') {
            method.call(scope, event);
            return;
          }
        }

        try {
          compileStatement(expression)(scope, event);
        } catch (e) {
          console.error('[Lumia] 事件处理出错: ' + expression, e);
        }
      };

      node.addEventListener(eventName, handler, {
        once: modifiers.indexOf('once') !== -1,
        capture: modifiers.indexOf('capture') !== -1,
        passive: modifiers.indexOf('passive') !== -1,
      });
    }

    /** 双向绑定 */
    bindModel(node, expression, scope, modifiers = []) {
      const tag = node.tagName.toLowerCase();
      const type = node.type;
      const setter = compileStatement(expression + ' = $event');

      if (type === 'checkbox') {
        this.watchEffect(() => { node.checked = !!evaluate(expression, scope); });
        node.addEventListener('change', () => setter(scope, node.checked));
        return;
      }

      if (type === 'radio') {
        this.watchEffect(() => { node.checked = evaluate(expression, scope) === node.value; });
        node.addEventListener('change', () => { if (node.checked) setter(scope, node.value); });
        return;
      }

      if (tag === 'select') {
        this.watchEffect(() => {
          const value = evaluate(expression, scope);
          // 选项可能还没渲染完，等一个 tick
          nextTick(() => { node.value = value === undefined || value === null ? '' : value; });
        });
        node.addEventListener('change', () => setter(scope, node.value));
        return;
      }

      this.watchEffect(() => {
        const value = evaluate(expression, scope);
        const normalized = value === undefined || value === null ? '' : String(value);

        // 避免打断用户正在进行的输入
        if (node.value !== normalized) node.value = normalized;
      });

      const eventName = modifiers.indexOf('lazy') !== -1 ? 'change' : 'input';

      node.addEventListener(eventName, () => {
        let value = node.value;

        if (modifiers.indexOf('trim') !== -1) value = value.trim();
        if (modifiers.indexOf('number') !== -1) {
          const parsed = parseFloat(value);
          value = isNaN(parsed) ? value : parsed;
        }

        setter(scope, value);
      });
    }

    bindShow(node, expression, scope) {
      const original = node.style.display === 'none' ? '' : node.style.display;

      this.watchEffect(() => {
        node.style.display = evaluate(expression, scope) ? original : 'none';
      });
    }

    /**
     * v-if / v-else-if / v-else
     * 用注释节点占位，条件为真时插入克隆的模板。
     */
    compileIf(node, scope) {
      const branches = [];
      const anchor = document.createComment('v-if');

      node.parentNode.insertBefore(anchor, node);

      let current = node;
      branches.push({ expression: current.getAttribute('v-if'), template: current });
      current.removeAttribute('v-if');
      current.parentNode.removeChild(current);

      // 收集紧邻的 v-else-if / v-else
      let sibling = anchor.nextSibling;

      while (sibling) {
        // 跳过空白文本
        if (sibling.nodeType === 3 && !sibling.textContent.trim()) {
          sibling = sibling.nextSibling;
          continue;
        }

        if (sibling.nodeType !== 1) break;

        if (sibling.hasAttribute('v-else-if')) {
          const expression = sibling.getAttribute('v-else-if');
          sibling.removeAttribute('v-else-if');
          branches.push({ expression, template: sibling });
        } else if (sibling.hasAttribute('v-else')) {
          sibling.removeAttribute('v-else');
          branches.push({ expression: 'true', template: sibling });
        } else {
          break;
        }

        // 标记为已接管，父级遍历到它时会跳过
        sibling.__lumiaSkip = true;

        const next = sibling.nextSibling;
        sibling.parentNode.removeChild(sibling);
        sibling = next;
      }

      let mounted = null;
      let activeIndex = -1;
      let childEffects = [];

      this.watchEffect(() => {
        let matchedIndex = -1;

        for (let i = 0; i < branches.length; i++) {
          if (evaluate(branches[i].expression, scope)) {
            matchedIndex = i;
            break;
          }
        }

        if (matchedIndex === activeIndex) return;

        if (mounted && mounted.parentNode) mounted.parentNode.removeChild(mounted);

        // 回收上一个分支的 effect，避免绑定在已移除节点上继续运行
        childEffects.forEach((runner) => runner.stop());
        childEffects = [];

        mounted = null;
        activeIndex = matchedIndex;

        if (matchedIndex === -1) return;

        const clone = branches[matchedIndex].template.cloneNode(true);
        anchor.parentNode.insertBefore(clone, anchor);
        mounted = clone;

        childEffects = this.compileInGroup(clone, scope);
      });
    }

    /**
     * v-for="(item, index) in list"
     * 每次列表变化整体重建，实现简单且对中小列表足够快。
     */
    compileFor(node, scope) {
      const expression = node.getAttribute('v-for');
      const matched = expression.match(/^\s*(?:\(([^)]+)\)|(\w+))\s+(?:in|of)\s+(.+?)\s*$/);

      if (!matched) {
        console.error('[Lumia] v-for 语法错误: ' + expression);
        return;
      }

      const declarations = (matched[1] || matched[2]).split(',').map((s) => s.trim());
      const itemName = declarations[0];
      const indexName = declarations[1] || '$index';
      const listExpression = matched[3];

      node.removeAttribute('v-for');

      const template = node.cloneNode(true);
      const anchor = document.createComment('v-for');

      node.parentNode.insertBefore(anchor, node);
      node.parentNode.removeChild(node);

      let rendered = [];
      let childEffects = [];

      this.watchEffect(() => {
        const list = evaluate(listExpression, scope) || [];

        rendered.forEach((el) => el.parentNode && el.parentNode.removeChild(el));
        childEffects.forEach((runner) => runner.stop());

        rendered = [];
        childEffects = [];

        const items = Array.isArray(list)
          ? list.map((item, index) => [item, index])
          : Object.keys(list).map((key) => [list[key], key]);

        items.forEach(([item, index]) => {
          // 子作用域通过原型链继承父作用域，读父变量、写循环变量互不干扰
          const childScope = Object.create(scope);
          childScope[itemName] = item;
          childScope[indexName] = index;

          const clone = template.cloneNode(true);
          anchor.parentNode.insertBefore(clone, anchor);
          rendered.push(clone);

          childEffects = childEffects.concat(this.compileInGroup(clone, childScope));
        });
      });
    }

    /** 挂载子组件 */
    mountComponent(node, tag, parentScope) {
      const definition = this.app.components[tag];
      const props = {};

      Array.from(node.attributes).forEach((attribute) => {
        const name = attribute.name;

        if (name[0] === ':' || name.indexOf('v-bind:') === 0) {
          const key = camelize(name[0] === ':' ? name.slice(1) : name.slice(7));
          // 父作用域的值：保持响应式联动
          Object.defineProperty(props, key, {
            get: () => evaluate(attribute.value, parentScope),
            enumerable: true,
          });
        } else if (name[0] === '@') {
          const eventName = name.slice(1);
          props['on' + capitalize(camelize(eventName))] = (payload) => {
            const childScope = Object.create(parentScope);
            childScope.$event = payload;
            compileStatement(attribute.value)(childScope, payload);
          };
        } else {
          props[camelize(name)] = attribute.value;
        }
      });

      const instance = createInstance(this.app, definition, props, node.innerHTML);
      const container = document.createElement('div');

      container.innerHTML = definition.template;

      const fragment = document.createDocumentFragment();
      Array.from(container.childNodes).forEach((child) => fragment.appendChild(child));

      const roots = Array.from(fragment.childNodes);

      node.parentNode.insertBefore(fragment, node);
      node.parentNode.removeChild(node);

      const compiler = new Compiler(this.app);
      roots.forEach((root) => compiler.compile(root, instance.scope));

      instance.el = roots[0];

      if (instance.definition.mounted) {
        nextTick(() => instance.definition.mounted.call(instance.scope));
      }
    }

    destroy() {
      this.effects.forEach((runner) => runner.stop());
      this.effects = [];
    }
  }

  /* ================================================================== */
  /* 4. 组件实例与应用                                                    */
  /* ================================================================== */

  function createInstance(app, definition, props = {}, slot = '') {
    const data = typeof definition.data === 'function' ? definition.data() : (definition.data || {});
    const state = reactive(data);

    const scope = Object.create(null);

    scope.$refs = {};
    scope.$slot = slot;
    scope.$app = app;
    scope.$nextTick = nextTick;
    scope.$emit = (event, payload) => {
      const handler = props['on' + capitalize(camelize(event))];
      if (typeof handler === 'function') handler(payload);
    };

    // props：只读地暴露到作用域
    Object.keys(props).forEach((key) => {
      if (key.indexOf('on') === 0) return;

      Object.defineProperty(scope, key, {
        get: () => props[key],
        enumerable: true,
      });
    });

    // data：代理到响应式对象
    Object.keys(data).forEach((key) => {
      Object.defineProperty(scope, key, {
        get: () => state[key],
        set: (value) => { state[key] = value; },
        enumerable: true,
        configurable: true,
      });
    });

    // computed
    Object.keys(definition.computed || {}).forEach((key) => {
      const box = computed(() => definition.computed[key].call(scope));

      Object.defineProperty(scope, key, {
        get: () => box.value,
        enumerable: true,
      });
    });

    // methods
    Object.keys(definition.methods || {}).forEach((key) => {
      scope[key] = definition.methods[key].bind(scope);
    });

    // watch：键支持 "form.email" 这样的路径
    Object.keys(definition.watch || {}).forEach((key) => {
      const path = key.split('.');

      const getter = () => path.reduce(
        (value, segment) => (value === undefined || value === null ? undefined : value[segment]),
        scope
      );

      watch(getter, definition.watch[key].bind(scope));
    });

    const instance = { app, definition, scope, state, props, el: null };

    scope.$instance = instance;

    return instance;
  }

  class App {
    constructor(options) {
      this.options = options;
      this.components = {};
      this.instance = null;
      this.compiler = null;
    }

    /** 注册全局组件 */
    component(name, definition) {
      this.components[name.toLowerCase()] = definition;
      return this;
    }

    /** 挂载到 DOM */
    mount(selector) {
      const el = typeof selector === 'string' ? document.querySelector(selector) : selector;

      if (!el) {
        console.error('[Lumia] 挂载失败，未找到元素: ' + selector);
        return this;
      }

      this.instance = createInstance(this, this.options);
      this.instance.el = el;

      if (this.options.created) this.options.created.call(this.instance.scope);

      this.compiler = new Compiler(this);
      this.compiler.compile(el, this.instance.scope);

      el.removeAttribute('v-cloak');

      if (this.options.mounted) {
        nextTick(() => this.options.mounted.call(this.instance.scope));
      }

      return this;
    }

    unmount() {
      if (this.compiler) this.compiler.destroy();
      if (this.options.unmounted) this.options.unmounted.call(this.instance.scope);
    }
  }

  function createApp(options) {
    return new App(options || {});
  }

  /* ================================================================== */
  /* 5. 工具函数                                                         */
  /* ================================================================== */

  function normalizeClass(value) {
    if (!value) return '';
    if (typeof value === 'string') return value;

    if (Array.isArray(value)) return value.map(normalizeClass).filter(Boolean).join(' ');

    if (isObject(value)) {
      return Object.keys(value).filter((key) => value[key]).join(' ');
    }

    return '';
  }

  function camelize(value) {
    return value.replace(/-(\w)/g, (_, c) => c.toUpperCase());
  }

  function hyphenate(value) {
    return value.replace(/\B([A-Z])/g, '-$1').toLowerCase();
  }

  function capitalize(value) {
    return value.charAt(0).toUpperCase() + value.slice(1);
  }

  /* ================================================================== */
  /* 6. HTTP 客户端（约定 Lumia 后端的响应结构）                           */
  /* ================================================================== */

  const http = {
    /** CSRF 令牌，由页面注入 */
    token: null,

    async request(method, url, data) {
      const headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      };

      if (this.token) headers['X-CSRF-TOKEN'] = this.token;

      const options = { method, headers, credentials: 'same-origin' };

      if (data !== undefined && method !== 'GET') {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(data);
      }

      const response = await fetch(url, options);
      const text = await response.text();

      let payload;

      try {
        payload = text ? JSON.parse(text) : {};
      } catch (e) {
        throw { status: response.status, message: '服务器返回了非 JSON 响应', raw: text };
      }

      if (!response.ok) {
        throw {
          status: response.status,
          message: payload.message || '请求失败',
          errors: payload.errors || {},
        };
      }

      return payload;
    },

    get(url) { return this.request('GET', url); },
    post(url, data) { return this.request('POST', url, data); },
    put(url, data) { return this.request('PUT', url, data); },
    delete(url) { return this.request('DELETE', url); },
  };

  /* ================================================================== */

  const Lumia = {
    version: '1.0.0',
    createApp,
    reactive,
    effect,
    computed,
    watch,
    nextTick,
    http,
  };

  if (typeof module !== 'undefined' && module.exports) module.exports = Lumia;

  global.Lumia = Lumia;
})(typeof window !== 'undefined' ? window : globalThis);
