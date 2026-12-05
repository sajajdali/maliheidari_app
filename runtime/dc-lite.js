/*
 * dc-lite.js — a small offline renderer for the clinic's design screens.
 * Each page carries its template as a JSON tree plus a `Component` class
 * (same code as the design canvas). This file turns the template into
 * Preact elements, fills {{holes}}, expands <sc-for>/<sc-if>, and wires events.
 * Requires preact.umd.js (window.preact) loaded first.
 */
(function () {
  var h = preact.h, render = preact.render;
  var BOOL_ATTRS = { checked: 1, disabled: 1, selected: 1, readonly: 1, required: 1, multiple: 1, hidden: 1, autofocus: 1, open: 1 };
  var DROP_ATTRS = { 'hint-placeholder-count': 1, 'hint-placeholder-val': 1 };
  var HOLE = /\{\{\s*([^}]*?)\s*\}\}/g;
  var ONLY_HOLE = /^\{\{\s*([^}]*?)\s*\}\}$/;

  function lookup(expr, scope) {
    if (expr === 'true') return true;
    if (expr === 'false') return false;
    if (expr === 'null') return null;
    if (/^-?\d+(\.\d+)?$/.test(expr)) return Number(expr);
    if (/^(['"]).*\1$/.test(expr)) return expr.slice(1, -1);
    var parts = expr.split('.');
    var v = scope;
    for (var i = 0; i < parts.length; i++) {
      if (v == null) return undefined;
      v = v[parts[i]];
    }
    return v;
  }
  function str(v) { return v == null || v === false ? '' : String(v); }
  function interp(text, scope) {
    var m = ONLY_HOLE.exec(text);
    if (m) return lookup(m[1], scope);
    return text.replace(HOLE, function (_, e) { return str(lookup(e, scope)); });
  }
  function truthy(v) { return !(v === false || v === 'false' || v == null || v === '' || v === 0); }
  function child(scope, name, val) { var s = Object.create(scope); s[name] = val; return s; }

  function build(node, scope, out) {
    if (typeof node === 'string') {
      if (node.indexOf('{{') < 0) { out.push(node); return; }
      var v = interp(node, scope);
      if (v != null && v !== false) out.push(typeof v === 'object' ? JSON.stringify(v) : String(v));
      return;
    }
    var tag = node[0], attrs = node[1], kids = node[2];
    if (tag === 'sc-for') {
      var list = interp(attrs.list, scope) || [];
      var as = attrs.as || 'item';
      for (var i = 0; i < list.length; i++) {
        var s = child(scope, as, list[i]);
        s[as + 'Index'] = i;
        for (var k = 0; k < kids.length; k++) build(kids[k], s, out);
      }
      return;
    }
    if (tag === 'sc-if') {
      if (truthy(interp(attrs.value, scope))) for (var j = 0; j < kids.length; j++) build(kids[j], scope, out);
      return;
    }
    var props = {};
    for (var name in attrs) {
      if (DROP_ATTRS[name]) continue;
      var raw = attrs[name];
      var val = raw.indexOf('{{') >= 0 ? interp(raw, scope) : raw;
      var lname = name.toLowerCase();
      if (BOOL_ATTRS[lname]) {
        val = raw === '' ? true : truthy(val);
        if (!val) continue;
      }
      if (lname.slice(0, 2) === 'on') {
        if (typeof val !== 'function') continue;
        props['on' + lname.charAt(2).toUpperCase() + lname.slice(3)] = val;
        continue;
      }
      if (lname === 'value' && (tag === 'input' || tag === 'textarea' || tag === 'select')) { props.value = val == null ? '' : val; continue; }
      if (val === undefined || val === null || val === false) continue;
      props[name] = val;
    }
    var children = [];
    for (var c = 0; c < kids.length; c++) build(kids[c], scope, children);
    out.push(h.apply(null, [tag, props].concat(children)));
  }

  function DCLogic(props) { this.props = props || {}; this.state = {}; this.__host = null; }
  DCLogic.prototype.setState = function (u, cb) {
    var next = typeof u === 'function' ? u(this.state, this.props) : u;
    if (next == null) return;
    this.state = Object.assign({}, this.state, next);
    if (this.__host) this.__host.setState({ v: (this.__host.state.v || 0) + 1 }, cb);
  };
  DCLogic.prototype.forceUpdate = function (cb) { if (this.__host) this.__host.setState({ v: (this.__host.state.v || 0) + 1 }, cb); };
  DCLogic.prototype.renderVals = function () { return {}; };

  function readProps(spec) {
    var props = {};
    for (var k in spec) if (k.charAt(0) !== '$' && spec[k] && 'default' in spec[k]) props[k] = spec[k]['default'];
    var q = new URLSearchParams(location.search);
    q.forEach(function (v, k) { props[k] = v === 'true' ? true : v === 'false' ? false : /^-?\d+(\.\d+)?$/.test(v) ? Number(v) : v; });
    return props;
  }

  function mount(template, factory, spec) {
    var Comp = factory(DCLogic);
    var props = readProps(spec || {});
    function Host() { preact.Component.call(this); this.state = { v: 0 }; this.inst = new Comp(props); this.inst.props = props; this.inst.__host = this; }
    Host.prototype = Object.create(preact.Component.prototype);
    Host.prototype.constructor = Host;
    Host.prototype.componentDidMount = function () { if (this.inst.componentDidMount) this.inst.componentDidMount(); };
    Host.prototype.componentWillUnmount = function () { if (this.inst.componentWillUnmount) this.inst.componentWillUnmount(); };
    Host.prototype.render = function () {
      var vals;
      try { vals = this.inst.renderVals() || {}; } catch (e) { console.error(e); vals = {}; }
      var out = [];
      for (var i = 0; i < template.length; i++) build(template[i], vals, out);
      return h(preact.Fragment, null, out);
    };
    render(h(Host, null), document.getElementById('dc-root'));
  }

  window.DC = { mount: mount };
})();
