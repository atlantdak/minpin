//#region node_modules/preact/dist/preact.module.js
var e, t, n, r, i, a, o, s, c, l, u, d, f = {}, p = [], m = /acit|ex(?:s|g|n|p|$)|rph|grid|ows|mnc|ntw|ine[ch]|zoo|^ord|itera/i, h = Array.isArray;
function g(e, t) {
	for (var n in t) e[n] = t[n];
	return e;
}
function _(e) {
	e && e.parentNode && e.parentNode.removeChild(e);
}
function v(t, n, r) {
	var i, a, o, s = {};
	for (o in n) o == "key" ? i = n[o] : o == "ref" ? a = n[o] : s[o] = n[o];
	if (arguments.length > 2 && (s.children = arguments.length > 3 ? e.call(arguments, 2) : r), typeof t == "function" && t.defaultProps != null) for (o in t.defaultProps) s[o] === void 0 && (s[o] = t.defaultProps[o]);
	return y(t, s, i, a, null);
}
function y(e, r, i, a, o) {
	var s = {
		type: e,
		props: r,
		key: i,
		ref: a,
		__k: null,
		__: null,
		__b: 0,
		__e: null,
		__c: null,
		constructor: void 0,
		__v: o ?? ++n,
		__i: -1,
		__u: 0
	};
	return o == null && t.vnode != null && t.vnode(s), s;
}
function b(e) {
	return e.children;
}
function x(e, t) {
	this.props = e, this.context = t;
}
function S(e, t) {
	if (t == null) return e.__ ? S(e.__, e.__i + 1) : null;
	for (var n; t < e.__k.length; t++) if ((n = e.__k[t]) != null && n.__e != null) return n.__e;
	return typeof e.type == "function" ? S(e) : null;
}
function C(e) {
	if (e.__P && e.__d) {
		var n = e.__v, r = n.__e, i = [], a = [], o = g({}, n);
		o.__v = n.__v + 1, t.vnode && t.vnode(o), oe(e.__P, o, n, e.__n, e.__P.namespaceURI, 32 & n.__u ? [r] : null, i, r ?? S(n), !!(32 & n.__u), a), o.__v = n.__v, o.__.__k[o.__i] = o, ce(i, o, a), n.__e = n.__ = null, o.__e != r && w(o);
	}
}
function w(e) {
	if ((e = e.__) != null && e.__c != null) return e.__e = e.__c.base = null, e.__k.some(function(t) {
		if (t != null && t.__e != null) return e.__e = e.__c.base = t.__e;
	}), w(e);
}
function T(e) {
	(!e.__d && (e.__d = !0) && i.push(e) && !E.__r++ || a != t.debounceRendering) && ((a = t.debounceRendering) || o)(E);
}
function E() {
	try {
		for (var e, t = 1; i.length;) i.length > t && i.sort(s), e = i.shift(), t = i.length, C(e);
	} finally {
		i.length = E.__r = 0;
	}
}
function ee(e, t, n, r, i, a, o, s, c, l, u) {
	var d, m, h, g, _, v, y, b = r && r.__k || p, x = t.length;
	for (c = te(n, t, b, c, x), d = 0; d < x; d++) (h = n.__k[d]) != null && (m = h.__i != -1 && b[h.__i] || f, h.__i = d, v = oe(e, h, m, i, a, o, s, c, l, u), g = h.__e, h.ref && m.ref != h.ref && (m.ref && de(m.ref, null, h), u.push(h.ref, h.__c || g, h)), _ == null && g != null && (_ = g), (y = !!(4 & h.__u)) || m.__k === h.__k ? c = ne(h, c, e, y) : typeof h.type == "function" && v !== void 0 ? c = v : g && (c = g.nextSibling), h.__u &= -7);
	return n.__e = _, c;
}
function te(e, t, n, r, i) {
	var a, o, s, c, l, u = n.length, d = u, f = 0;
	for (e.__k = Array(i), a = 0; a < i; a++) (o = t[a]) != null && typeof o != "boolean" && typeof o != "function" ? (typeof o == "string" || typeof o == "number" || typeof o == "bigint" || o.constructor == String ? o = e.__k[a] = y(null, o, null, null, null) : h(o) ? o = e.__k[a] = y(b, { children: o }, null, null, null) : o.constructor === void 0 && o.__b > 0 ? o = e.__k[a] = y(o.type, o.props, o.key, o.ref ? o.ref : null, o.__v) : e.__k[a] = o, c = a + f, o.__ = e, o.__b = e.__b + 1, s = null, (l = o.__i = re(o, n, c, d)) != -1 && (d--, (s = n[l]) && (s.__u |= 2)), s == null || s.__v == null ? (l == -1 && (i > u ? f-- : i < u && f++), typeof o.type != "function" && (o.__u |= 4)) : l != c && (l == c - 1 ? f-- : l == c + 1 ? f++ : (l > c ? f-- : f++, o.__u |= 4))) : e.__k[a] = null;
	if (d) for (a = 0; a < u; a++) (s = n[a]) != null && !(2 & s.__u) && (s.__e == r && (r = S(s)), fe(s, s));
	return r;
}
function ne(e, t, n, r) {
	var i, a;
	if (typeof e.type == "function") {
		for (i = e.__k, a = 0; i && a < i.length; a++) i[a] && (i[a].__ = e, t = ne(i[a], t, n, r));
		return t;
	}
	e.__e != t && (r && (t && e.type && !t.parentNode && (t = S(e)), n.insertBefore(e.__e, t || null)), t = e.__e);
	do
		t &&= t.nextSibling;
	while (t != null && t.nodeType == 8);
	return t;
}
function re(e, t, n, r) {
	var i, a, o, s = e.key, c = e.type, l = t[n], u = l != null && (2 & l.__u) == 0;
	if (l === null && s == null || u && s == l.key && c == l.type) return n;
	if (r > (u ? 1 : 0)) {
		for (i = n - 1, a = n + 1; i >= 0 || a < t.length;) if ((l = t[o = i >= 0 ? i-- : a++]) != null && !(2 & l.__u) && s == l.key && c == l.type) return o;
	}
	return -1;
}
function ie(e, t, n) {
	t[0] == "-" ? e.setProperty(t, n ?? "") : e[t] = n == null ? "" : typeof n != "number" || m.test(t) ? n : n + "px";
}
function ae(e, t, n, r, i) {
	var a, o;
	n: if (t == "style") if (typeof n == "string") e.style.cssText = n;
	else {
		if (typeof r == "string" && (e.style.cssText = r = ""), r) for (t in r) n && t in n || ie(e.style, t, "");
		if (n) for (t in n) r && n[t] == r[t] || ie(e.style, t, n[t]);
	}
	else if (t[0] == "o" && t[1] == "n") a = t != (t = t.replace(c, "$1")), o = t.toLowerCase(), t = o in e || t == "onFocusOut" || t == "onFocusIn" ? o.slice(2) : t.slice(2), e.l ||= {}, e.l[t + a] = n, n ? r ? n.u = r.u : (n.u = l, e.addEventListener(t, a ? d : u, a)) : e.removeEventListener(t, a ? d : u, a);
	else {
		if (i == "http://www.w3.org/2000/svg") t = t.replace(/xlink(H|:h)/, "h").replace(/sName$/, "s");
		else if (t != "width" && t != "height" && t != "href" && t != "list" && t != "form" && t != "tabIndex" && t != "download" && t != "rowSpan" && t != "colSpan" && t != "role" && t != "popover" && t in e) try {
			e[t] = n ?? "";
			break n;
		} catch {}
		typeof n == "function" || (n == null || !1 === n && t[4] != "-" ? e.removeAttribute(t) : e.setAttribute(t, t == "popover" && n == 1 ? "" : n));
	}
}
function D(e) {
	return function(n) {
		if (this.l) {
			var r = this.l[n.type + e];
			if (n.t == null) n.t = l++;
			else if (n.t < r.u) return;
			return r(t.event ? t.event(n) : n);
		}
	};
}
function oe(e, n, r, i, a, o, s, c, l, u) {
	var d, f, m, v, y, S, C, w, T, E, te, ne, re, ie, ae, D = n.type;
	if (n.constructor !== void 0) return null;
	128 & r.__u && (l = !!(32 & r.__u), o = [c = n.__e = r.__e]), (d = t.__b) && d(n);
	n: if (typeof D == "function") try {
		if (w = n.props, T = D.prototype && D.prototype.render, E = (d = D.contextType) && i[d.__c], te = d ? E ? E.props.value : d.__ : i, r.__c ? C = (f = n.__c = r.__c).__ = f.__E : (T ? n.__c = f = new D(w, te) : (n.__c = f = new x(w, te), f.constructor = D, f.render = pe), E && E.sub(f), f.state ||= {}, f.__n = i, m = f.__d = !0, f.__h = [], f._sb = []), T && f.__s == null && (f.__s = f.state), T && D.getDerivedStateFromProps != null && (f.__s == f.state && (f.__s = g({}, f.__s)), g(f.__s, D.getDerivedStateFromProps(w, f.__s))), v = f.props, y = f.state, f.__v = n, m) T && D.getDerivedStateFromProps == null && f.componentWillMount != null && f.componentWillMount(), T && f.componentDidMount != null && f.__h.push(f.componentDidMount);
		else {
			if (T && D.getDerivedStateFromProps == null && w !== v && f.componentWillReceiveProps != null && f.componentWillReceiveProps(w, te), n.__v == r.__v || !f.__e && f.shouldComponentUpdate != null && !1 === f.shouldComponentUpdate(w, f.__s, te)) {
				n.__v != r.__v && (f.props = w, f.state = f.__s, f.__d = !1), n.__e = r.__e, n.__k = r.__k, n.__k.some(function(e) {
					e && (e.__ = n);
				}), p.push.apply(f.__h, f._sb), f._sb = [], f.__h.length && s.push(f);
				break n;
			}
			f.componentWillUpdate != null && f.componentWillUpdate(w, f.__s, te), T && f.componentDidUpdate != null && f.__h.push(function() {
				f.componentDidUpdate(v, y, S);
			});
		}
		if (f.context = te, f.props = w, f.__P = e, f.__e = !1, ne = t.__r, re = 0, T) f.state = f.__s, f.__d = !1, ne && ne(n), d = f.render(f.props, f.state, f.context), p.push.apply(f.__h, f._sb), f._sb = [];
		else do
			f.__d = !1, ne && ne(n), d = f.render(f.props, f.state, f.context), f.state = f.__s;
		while (f.__d && ++re < 25);
		f.state = f.__s, f.getChildContext != null && (i = g(g({}, i), f.getChildContext())), T && !m && f.getSnapshotBeforeUpdate != null && (S = f.getSnapshotBeforeUpdate(v, y)), ie = d != null && d.type === b && d.key == null ? le(d.props.children) : d, c = ee(e, h(ie) ? ie : [ie], n, r, i, a, o, s, c, l, u), f.base = n.__e, n.__u &= -161, f.__h.length && s.push(f), C && (f.__E = f.__ = null);
	} catch (e) {
		if (n.__v = null, l || o != null) if (e.then) {
			for (n.__u |= l ? 160 : 128; c && c.nodeType == 8 && c.nextSibling;) c = c.nextSibling;
			o[o.indexOf(c)] = null, n.__e = c;
		} else {
			for (ae = o.length; ae--;) _(o[ae]);
			se(n);
		}
		else n.__e = r.__e, n.__k = r.__k, e.then || se(n);
		t.__e(e, n, r);
	}
	else o == null && n.__v == r.__v ? (n.__k = r.__k, n.__e = r.__e) : c = n.__e = ue(r.__e, n, r, i, a, o, s, l, u);
	return (d = t.diffed) && d(n), 128 & n.__u ? void 0 : c;
}
function se(e) {
	e && (e.__c && (e.__c.__e = !0), e.__k && e.__k.some(se));
}
function ce(e, n, r) {
	for (var i = 0; i < r.length; i++) de(r[i], r[++i], r[++i]);
	t.__c && t.__c(n, e), e.some(function(n) {
		try {
			e = n.__h, n.__h = [], e.some(function(e) {
				e.call(n);
			});
		} catch (e) {
			t.__e(e, n.__v);
		}
	});
}
function le(e) {
	return typeof e != "object" || !e || e.__b > 0 ? e : h(e) ? e.map(le) : g({}, e);
}
function ue(n, r, i, a, o, s, c, l, u) {
	var d, p, m, g, v, y, b, x = i.props || f, C = r.props, w = r.type;
	if (w == "svg" ? o = "http://www.w3.org/2000/svg" : w == "math" ? o = "http://www.w3.org/1998/Math/MathML" : o ||= "http://www.w3.org/1999/xhtml", s != null) {
		for (d = 0; d < s.length; d++) if ((v = s[d]) && "setAttribute" in v == !!w && (w ? v.localName == w : v.nodeType == 3)) {
			n = v, s[d] = null;
			break;
		}
	}
	if (n == null) {
		if (w == null) return document.createTextNode(C);
		n = document.createElementNS(o, w, C.is && C), l &&= (t.__m && t.__m(r, s), !1), s = null;
	}
	if (w == null) x === C || l && n.data == C || (n.data = C);
	else {
		if (s &&= e.call(n.childNodes), !l && s != null) for (x = {}, d = 0; d < n.attributes.length; d++) x[(v = n.attributes[d]).name] = v.value;
		for (d in x) v = x[d], d == "dangerouslySetInnerHTML" ? m = v : d == "children" || d in C || d == "value" && "defaultValue" in C || d == "checked" && "defaultChecked" in C || ae(n, d, null, v, o);
		for (d in C) v = C[d], d == "children" ? g = v : d == "dangerouslySetInnerHTML" ? p = v : d == "value" ? y = v : d == "checked" ? b = v : l && typeof v != "function" || x[d] === v || ae(n, d, v, x[d], o);
		if (p) l || m && (p.__html == m.__html || p.__html == n.innerHTML) || (n.innerHTML = p.__html), r.__k = [];
		else if (m && (n.innerHTML = ""), ee(r.type == "template" ? n.content : n, h(g) ? g : [g], r, i, a, w == "foreignObject" ? "http://www.w3.org/1999/xhtml" : o, s, c, s ? s[0] : i.__k && S(i, 0), l, u), s != null) for (d = s.length; d--;) _(s[d]);
		l || (d = "value", w == "progress" && y == null ? n.removeAttribute("value") : y != null && (y !== n[d] || w == "progress" && !y || w == "option" && y != x[d]) && ae(n, d, y, x[d], o), d = "checked", b != null && b != n[d] && ae(n, d, b, x[d], o));
	}
	return n;
}
function de(e, n, r) {
	try {
		if (typeof e == "function") {
			var i = typeof e.__u == "function";
			i && e.__u(), i && n == null || (e.__u = e(n));
		} else e.current = n;
	} catch (e) {
		t.__e(e, r);
	}
}
function fe(e, n, r) {
	var i, a;
	if (t.unmount && t.unmount(e), (i = e.ref) && (i.current && i.current != e.__e || de(i, null, n)), (i = e.__c) != null) {
		if (i.componentWillUnmount) try {
			i.componentWillUnmount();
		} catch (e) {
			t.__e(e, n);
		}
		i.base = i.__P = null;
	}
	if (i = e.__k) for (a = 0; a < i.length; a++) i[a] && fe(i[a], n, r || typeof e.type != "function");
	r || _(e.__e), e.__c = e.__ = e.__e = void 0;
}
function pe(e, t, n) {
	return this.constructor(e, n);
}
function me(n, r, i) {
	var a, o, s, c;
	r == document && (r = document.documentElement), t.__ && t.__(n, r), o = (a = typeof i == "function") ? null : i && i.__k || r.__k, s = [], c = [], oe(r, n = (!a && i || r).__k = v(b, null, [n]), o || f, f, r.namespaceURI, !a && i ? [i] : o ? null : r.firstChild ? e.call(r.childNodes) : null, s, !a && i ? i : o ? o.__e : r.firstChild, a, c), ce(s, n, c);
}
e = p.slice, t = { __e: function(e, t, n, r) {
	for (var i, a, o; t = t.__;) if ((i = t.__c) && !i.__) try {
		if ((a = i.constructor) && a.getDerivedStateFromError != null && (i.setState(a.getDerivedStateFromError(e)), o = i.__d), i.componentDidCatch != null && (i.componentDidCatch(e, r || {}), o = i.__d), o) return i.__E = i;
	} catch (t) {
		e = t;
	}
	throw e;
} }, n = 0, r = function(e) {
	return e != null && e.constructor === void 0;
}, x.prototype.setState = function(e, t) {
	var n = this.__s != null && this.__s != this.state ? this.__s : this.__s = g({}, this.state);
	typeof e == "function" && (e = e(g({}, n), this.props)), e && g(n, e), e != null && this.__v && (t && this._sb.push(t), T(this));
}, x.prototype.forceUpdate = function(e) {
	this.__v && (this.__e = !0, e && this.__h.push(e), T(this));
}, x.prototype.render = b, i = [], o = typeof Promise == "function" ? Promise.prototype.then.bind(Promise.resolve()) : setTimeout, s = function(e, t) {
	return e.__v.__b - t.__v.__b;
}, E.__r = 0, c = /(PointerCapture)$|Capture$/i, l = 0, u = D(!1), d = D(!0);
//#endregion
//#region src/Frontend/AppointmentForm/core/i18n.js
function he() {
	try {
		return JSON.parse(document.getElementById("minpin-appointment-form-shared").textContent) || {};
	} catch {
		return {};
	}
}
var ge = he(), _e = ge.i18n || {}, ve = ge.locale || void 0;
function O(e, t) {
	return _e[e]?.[0] || e;
}
function k(e, ...t) {
	let n = 0;
	return e.replace(/%(?:(\d+)\$)?[sd]/g, (e, r) => String(t[r ? r - 1 : n++]));
}
//#endregion
//#region node_modules/preact/hooks/dist/hooks.module.js
var ye, A, be, xe, Se = 0, Ce = [], j = t, we = j.__b, Te = j.__r, Ee = j.diffed, De = j.__c, Oe = j.unmount, ke = j.__;
function Ae(e, t) {
	j.__h && j.__h(A, e, Se || t), Se = 0;
	var n = A.__H ||= {
		__: [],
		__h: []
	};
	return e >= n.__.length && n.__.push({}), n.__[e];
}
function M(e) {
	return Se = 1, N(Re, e);
}
function N(e, t, n) {
	var r = Ae(ye++, 2);
	if (r.t = e, !r.__c && (r.__ = [n ? n(t) : Re(void 0, t), function(e) {
		var t = r.__N ? r.__N[0] : r.__[0], n = r.t(t, e);
		t !== n && (r.__N = [n, r.__[1]], r.__c.setState({}));
	}], r.__c = A, !A.__f)) {
		var i = function(e, t, n) {
			if (!r.__c.__H) return !0;
			var i = r.__c.__H.__.filter(function(e) {
				return e.__c;
			});
			if (i.every(function(e) {
				return !e.__N;
			})) return !a || a.call(this, e, t, n);
			var o = r.__c.props !== e;
			return i.some(function(e) {
				if (e.__N) {
					var t = e.__[0];
					e.__ = e.__N, e.__N = void 0, t !== e.__[0] && (o = !0);
				}
			}), a && a.call(this, e, t, n) || o;
		};
		A.__f = !0;
		var a = A.shouldComponentUpdate, o = A.componentWillUpdate;
		A.componentWillUpdate = function(e, t, n) {
			if (this.__e) {
				var r = a;
				a = void 0, i(e, t, n), a = r;
			}
			o && o.call(this, e, t, n);
		}, A.shouldComponentUpdate = i;
	}
	return r.__N || r.__;
}
function P(e, t) {
	var n = Ae(ye++, 3);
	!j.__s && Le(n.__H, t) && (n.__ = e, n.u = t, A.__H.__h.push(n));
}
function je(e, t) {
	var n = Ae(ye++, 4);
	!j.__s && Le(n.__H, t) && (n.__ = e, n.u = t, A.__h.push(n));
}
function F(e) {
	return Se = 5, I(function() {
		return { current: e };
	}, []);
}
function I(e, t) {
	var n = Ae(ye++, 7);
	return Le(n.__H, t) && (n.__ = e(), n.__H = t, n.__h = e), n.__;
}
function Me(e, t) {
	return Se = 8, I(function() {
		return e;
	}, t);
}
function Ne() {
	for (var e; e = Ce.shift();) {
		var t = e.__H;
		if (e.__P && t) try {
			t.__h.some(Ie), t.__h.some(L), t.__h = [];
		} catch (n) {
			t.__h = [], j.__e(n, e.__v);
		}
	}
}
j.__b = function(e) {
	A = null, we && we(e);
}, j.__ = function(e, t) {
	e && t.__k && t.__k.__m && (e.__m = t.__k.__m), ke && ke(e, t);
}, j.__r = function(e) {
	Te && Te(e), ye = 0;
	var t = (A = e.__c).__H;
	t && (be === A ? (t.__h = [], A.__h = [], t.__.some(function(e) {
		e.__N && (e.__ = e.__N), e.u = e.__N = void 0;
	})) : (t.__h.some(Ie), t.__h.some(L), t.__h = [], ye = 0)), be = A;
}, j.diffed = function(e) {
	Ee && Ee(e);
	var t = e.__c;
	t && t.__H && (t.__H.__h.length && (Ce.push(t) !== 1 && xe === j.requestAnimationFrame || ((xe = j.requestAnimationFrame) || Fe)(Ne)), t.__H.__.some(function(e) {
		e.u && (e.__H = e.u), e.u = void 0;
	})), be = A = null;
}, j.__c = function(e, t) {
	t.some(function(e) {
		try {
			e.__h.some(Ie), e.__h = e.__h.filter(function(e) {
				return !e.__ || L(e);
			});
		} catch (n) {
			t.some(function(e) {
				e.__h &&= [];
			}), t = [], j.__e(n, e.__v);
		}
	}), De && De(e, t);
}, j.unmount = function(e) {
	Oe && Oe(e);
	var t, n = e.__c;
	n && n.__H && (n.__H.__.some(function(e) {
		try {
			Ie(e);
		} catch (e) {
			t = e;
		}
	}), n.__H = void 0, t && j.__e(t, n.__v));
};
var Pe = typeof requestAnimationFrame == "function";
function Fe(e) {
	var t, n = function() {
		clearTimeout(r), Pe && cancelAnimationFrame(t), setTimeout(e);
	}, r = setTimeout(n, 35);
	Pe && (t = requestAnimationFrame(n));
}
function Ie(e) {
	var t = A, n = e.__c;
	typeof n == "function" && (e.__c = void 0, n()), A = t;
}
function L(e) {
	var t = A;
	e.__c = e.__(), A = t;
}
function Le(e, t) {
	return !e || e.length !== t.length || t.some(function(t, n) {
		return t !== e[n];
	});
}
function Re(e, t) {
	return typeof t == "function" ? t(e) : t;
}
//#endregion
//#region node_modules/@preact/signals-core/dist/signals-core.module.js
var ze = Symbol.for("preact-signals");
function Be() {
	if (z > 1) z--;
	else {
		var e, t = !1;
		for ((function() {
			var e = Je;
			for (Je = void 0; e !== void 0;) e.S.v === e.v && (e.S.i = e.i), e = e.o;
		})(); We !== void 0;) {
			var n = We;
			for (We = void 0, Ge++; n !== void 0;) {
				var r = n.u;
				if (n.u = void 0, n.f &= -3, !(8 & n.f) && Ze(n)) try {
					n.c();
				} catch (n) {
					t ||= (e = n, !0);
				}
				n = r;
			}
		}
		if (Ge = 0, z--, t) throw e;
	}
}
function Ve(e) {
	if (z > 0) return e();
	qe = ++Ke, z++;
	try {
		return e();
	} finally {
		Be();
	}
}
var R = void 0;
function He(e) {
	var t = R;
	R = void 0;
	try {
		return e();
	} finally {
		R = t;
	}
}
var Ue, We = void 0, z = 0, Ge = 0, Ke = 0, qe = 0, Je = void 0, Ye = 0;
function Xe(e) {
	if (R !== void 0) {
		var t = e.n;
		if (t === void 0 || t.t !== R) return t = {
			i: 0,
			S: e,
			p: R.s,
			n: void 0,
			t: R,
			e: void 0,
			x: void 0,
			r: t
		}, R.s !== void 0 && (R.s.n = t), R.s = t, e.n = t, 32 & R.f && e.S(t), t;
		if (t.i === -1) return t.i = 0, t.n !== void 0 && (t.n.p = t.p, t.p !== void 0 && (t.p.n = t.n), t.p = R.s, t.n = void 0, R.s.n = t, R.s = t), t;
	}
}
function B(e, t) {
	this.v = e, this.i = 0, this.n = void 0, this.t = void 0, this.l = 0, this.W = t?.watched, this.Z = t?.unwatched, this.name = t?.name;
}
B.prototype.brand = ze, B.prototype.h = function() {
	return !0;
}, B.prototype.S = function(e) {
	var t = this, n = this.t;
	n !== e && e.e === void 0 && (e.x = n, this.t = e, n === void 0 ? He(function() {
		var e;
		(e = t.W) == null || e.call(t);
	}) : n.e = e);
}, B.prototype.U = function(e) {
	var t = this;
	if (this.t !== void 0) {
		var n = e.e, r = e.x;
		n !== void 0 && (n.x = r, e.e = void 0), r !== void 0 && (r.e = n, e.x = void 0), e === this.t && (this.t = r, r === void 0 && He(function() {
			var e;
			(e = t.Z) == null || e.call(t);
		}));
	}
}, B.prototype.subscribe = function(e) {
	var t = this;
	return ot(function() {
		var n = t.value, r = R;
		R = void 0;
		try {
			e(n);
		} finally {
			R = r;
		}
	}, { name: "sub" });
}, B.prototype.valueOf = function() {
	return this.value;
}, B.prototype.toString = function() {
	return this.value + "";
}, B.prototype.toJSON = function() {
	return this.value;
}, B.prototype.peek = function() {
	var e = R;
	R = void 0;
	try {
		return this.value;
	} finally {
		R = e;
	}
}, Object.defineProperty(B.prototype, "value", {
	get: function() {
		var e = Xe(this);
		return e !== void 0 && (e.i = this.i), this.v;
	},
	set: function(e) {
		if (e !== this.v) {
			if (Ge > 100) throw Error("Cycle detected");
			(function(e) {
				z !== 0 && Ge === 0 && e.l !== qe && (e.l = qe, Je = {
					S: e,
					v: e.v,
					i: e.i,
					o: Je
				});
			})(this), this.v = e, this.i++, Ye++, z++;
			try {
				for (var t = this.t; t !== void 0; t = t.x) t.t.N();
			} finally {
				Be();
			}
		}
	}
});
function V(e, t) {
	return new B(e, t);
}
function Ze(e) {
	for (var t = e.s; t !== void 0; t = t.n) if (t.S.i !== t.i || !t.S.h() || t.S.i !== t.i) return !0;
	return !1;
}
function Qe(e) {
	for (var t = e.s; t !== void 0; t = t.n) {
		var n = t.S.n;
		if (n !== void 0 && (t.r = n), t.S.n = t, t.i = -1, t.n === void 0) {
			e.s = t;
			break;
		}
	}
}
function $e(e) {
	for (var t = e.s, n = void 0; t !== void 0;) {
		var r = t.p;
		t.i === -1 ? (t.S.U(t), r !== void 0 && (r.n = t.n), t.n !== void 0 && (t.n.p = r)) : n = t, t.S.n = t.r, t.r !== void 0 && (t.r = void 0), t = r;
	}
	e.s = n;
}
function et(e, t) {
	B.call(this, void 0), this.x = e, this.s = void 0, this.g = Ye - 1, this.f = 4, this.W = t?.watched, this.Z = t?.unwatched, this.name = t?.name;
}
et.prototype = new B(), et.prototype.h = function() {
	if (this.f &= -3, 1 & this.f) return !1;
	if ((36 & this.f) == 32 || (this.f &= -5, this.g === Ye)) return !0;
	if (this.g = Ye, this.f |= 1, this.i > 0 && !Ze(this)) return this.f &= -2, !0;
	var e = R;
	try {
		Qe(this), R = this;
		var t = this.x();
		(16 & this.f || this.v !== t || this.i === 0) && (this.v = t, this.f &= -17, this.i++);
	} catch (e) {
		this.v = e, this.f |= 16, this.i++;
	}
	return R = e, $e(this), this.f &= -2, !0;
}, et.prototype.S = function(e) {
	if (this.t === void 0) {
		this.f |= 36;
		for (var t = this.s; t !== void 0; t = t.n) t.S.S(t);
	}
	B.prototype.S.call(this, e);
}, et.prototype.U = function(e) {
	if (this.t !== void 0 && (B.prototype.U.call(this, e), this.t === void 0)) {
		this.f &= -33;
		for (var t = this.s; t !== void 0; t = t.n) t.S.U(t);
	}
}, et.prototype.N = function() {
	if (!(2 & this.f)) {
		this.f |= 6;
		for (var e = this.t; e !== void 0; e = e.x) e.t.N();
	}
}, Object.defineProperty(et.prototype, "value", { get: function() {
	if (1 & this.f) throw Error("Cycle detected");
	var e = Xe(this);
	if (this.h(), e !== void 0 && (e.i = this.i), 16 & this.f) throw this.v;
	return this.v;
} });
function tt(e, t) {
	return new et(e, t);
}
function nt(e) {
	var t = e.m;
	if (e.m = void 0, typeof t == "function") {
		z++;
		var n = R;
		R = void 0;
		try {
			t();
		} catch (t) {
			throw e.f &= -2, e.f |= 8, rt(e), t;
		} finally {
			R = n, Be();
		}
	}
}
function rt(e) {
	for (var t = e.s; t !== void 0; t = t.n) t.S.U(t);
	e.x = void 0, e.s = void 0, nt(e);
}
function it(e) {
	if (R !== this) throw Error("Out-of-order effect");
	$e(this), R = e, this.f &= -2, 8 & this.f && rt(this), Be();
}
function at(e, t) {
	this.x = e, this.m = void 0, this.s = void 0, this.u = void 0, this.f = 32, this.name = t?.name, Ue && Ue.push(this);
}
at.prototype.c = function() {
	var e = this.S();
	try {
		if (8 & this.f || this.x === void 0) return;
		var t = this.x();
		typeof t == "function" && (this.m = t);
	} finally {
		e();
	}
}, at.prototype.S = function() {
	if (1 & this.f) throw Error("Cycle detected");
	this.f |= 1, this.f &= -9, nt(this), Qe(this), z++;
	var e = R;
	return R = this, it.bind(this, e);
}, at.prototype.N = function() {
	2 & this.f || (this.f |= 2, this.u = We, We = this);
}, at.prototype.d = function() {
	this.f |= 8, 1 & this.f || rt(this);
}, at.prototype.dispose = function() {
	this.d();
};
function ot(e, t) {
	var n = new at(e, t);
	try {
		n.c();
	} catch (e) {
		throw n.d(), e;
	}
	var r = n.d.bind(n);
	return r[Symbol.dispose] = r, r;
}
//#endregion
//#region node_modules/@preact/signals/dist/signals.module.js
var st, ct, lt = typeof window < "u" && !!window.__PREACT_SIGNALS_DEVTOOLS__, ut = [];
ot(function() {
	st = this.N;
})();
function dt(e, n) {
	t[e] = n.bind(null, t[e] || function() {});
}
function ft(e) {
	if (ct) {
		var t = ct;
		ct = void 0, t();
	}
	ct = e && e.S();
}
function pt(e) {
	var t = this, n = e.data, i = ht(n);
	i.value = n;
	var a = I(function() {
		for (var e = t, n = t.__v; n = n.__;) if (n.__c) {
			n.__c.__$f |= 4;
			break;
		}
		var a = tt(function() {
			var e = i.value.value;
			return e === 0 ? 0 : !0 === e ? "" : e || "";
		}), o = tt(function() {
			return !Array.isArray(a.value) && !r(a.value);
		}), s = ot(function() {
			if (this.N = vt, o.value) {
				var t = a.value;
				e.__v && e.__v.__e && e.__v.__e.nodeType === 3 && (e.__v.__e.data = t);
			}
		}), c = t.__$u.d;
		return t.__$u.d = function() {
			s(), c.call(this);
		}, [o, a];
	}, []), o = a[0], s = a[1];
	return o.value ? s.peek() : s.value;
}
pt.displayName = "ReactiveTextNode", Object.defineProperties(B.prototype, {
	constructor: {
		configurable: !0,
		value: void 0
	},
	type: {
		configurable: !0,
		value: pt
	},
	props: {
		configurable: !0,
		get: function() {
			var e = this;
			return { data: { get value() {
				return e.value;
			} } };
		}
	},
	__b: {
		configurable: !0,
		value: 1
	}
}), dt("__b", function(e, t) {
	if (typeof t.type == "string") {
		var n, r = t.props;
		for (var i in r) if (i !== "children") {
			var a = r[i];
			a instanceof B && (n || (t.__np = n = {}), n[i] = a, r[i] = a.peek());
		}
	}
	e(t);
}), dt("__r", function(e, t) {
	if (e(t), t.type !== b) {
		ft();
		var n, r = t.__c;
		r && (r.__$f &= -2, (n = r.__$u) === void 0 && (r.__$u = n = function(e, t) {
			var n;
			return ot(function() {
				n = this;
			}, { name: t }), n.c = e, n;
		}(function() {
			var e;
			lt && ((e = n.y) == null || e.call(n)), r.__$f |= 1, r.setState({});
		}, typeof t.type == "function" ? t.type.displayName || t.type.name : ""))), ft(n);
	}
}), dt("__e", function(e, t, n, r) {
	ft(), e(t, n, r);
}), dt("diffed", function(e, t) {
	ft();
	var n;
	if (typeof t.type == "string" && (n = t.__e)) {
		var r = t.__np, i = t.props;
		if (r) {
			var a = n.U;
			if (a) for (var o in a) {
				var s = a[o];
				s !== void 0 && !(o in r) && (s.d(), a[o] = void 0);
			}
			else a = {}, n.U = a;
			for (var c in r) {
				var l = a[c], u = r[c];
				l === void 0 ? (l = mt(n, c, u), a[c] = l) : l.o(u, i);
			}
			for (var d in r) i[d] = r[d];
		}
	}
	e(t);
});
function mt(e, t, n, r) {
	var i = t in e && e.ownerSVGElement === void 0, a = V(n), o = n.peek();
	return {
		o: function(e, t) {
			a.value = e, o = e.peek();
		},
		d: ot(function() {
			this.N = vt;
			var n = a.value.value;
			o === n ? o = void 0 : (o = void 0, i ? e[t] = n : n != null && (!1 !== n || t[4] === "-") ? e.setAttribute(t, n) : e.removeAttribute(t));
		})
	};
}
dt("unmount", function(e, t) {
	if (typeof t.type == "string") {
		var n = t.__e;
		if (n) {
			var r = n.U;
			if (r) for (var i in n.U = void 0, r) {
				var a = r[i];
				a && a.d();
			}
		}
		t.__np = void 0;
	} else {
		var o = t.__c;
		if (o) {
			var s = o.__$u;
			s && (o.__$u = void 0, s.d());
		}
	}
	e(t);
}), dt("__h", function(e, t, n, r) {
	(r < 3 || r === 9) && (t.__$f |= 2), e(t, n, r);
}), x.prototype.shouldComponentUpdate = function(e, t) {
	if (this.__R) return !0;
	var n = this.__$u, r = n && n.s !== void 0;
	for (var i in t) return !0;
	if (this.__f || typeof this.u == "boolean" && !0 === this.u) {
		var a = 2 & this.__$f;
		if (!(r || a || 4 & this.__$f) || 1 & this.__$f) return !0;
	} else if (!(r || 4 & this.__$f) || 3 & this.__$f) return !0;
	for (var o in e) if (o !== "__source" && e[o] !== this.props[o]) return !0;
	for (var s in this.props) if (!(s in e)) return !0;
	return !1;
};
function ht(e, t) {
	return I(function() {
		return V(e, t);
	}, []);
}
var gt = function(e) {
	queueMicrotask(function() {
		queueMicrotask(e);
	});
};
function _t() {
	Ve(function() {
		for (var e; e = ut.shift();) st.call(e);
	});
}
function vt() {
	ut.push(this) === 1 && (t.requestAnimationFrame || gt)(_t);
}
//#endregion
//#region src/Frontend/shared/sendForm.ts
function yt(e, t, n, r = {}) {
	let i = new XMLHttpRequest(), a = new Promise((e, t) => {
		let r = (e = "") => t({
			status: i.status,
			message: e
		});
		i.upload.onprogress = (e) => {
			e.lengthComputable && n(e.loaded / e.total);
		}, i.onerror = () => r(), i.onload = () => {
			let t = null;
			try {
				t = JSON.parse(i.responseText);
			} catch {}
			i.status >= 200 && i.status < 300 && t ? e(t) : r(typeof t?.message == "string" ? t.message : "");
		};
	});
	return i.open("POST", e), Object.entries(r).forEach(([e, t]) => i.setRequestHeader(e, t)), i.send(t), {
		done: a,
		cancel: () => i.abort()
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/api-client.js
var bt = class extends Error {
	constructor(e, t, n, r) {
		super(e), this.name = "ApiError", this.status = t, this.code = n, this.data = r;
	}
};
function H(e, t, n = {}) {
	let r = new URL(e + t, window.location.origin);
	return Object.entries(n).forEach(([e, t]) => {
		t != null && r.searchParams.set(e, String(t));
	}), r.toString();
}
async function xt(e, t, n = {}) {
	let { maxRetries: r = 2, retryDelay: i = 1e3 } = n, a;
	for (let n = 0; n <= r; n++) try {
		let n = await fetch(e, t);
		if (!n.ok) {
			let e = await n.json().catch(() => ({}));
			throw new bt(e.message || `HTTP ${n.status}`, n.status, e.code, e.data);
		}
		return await n.json();
	} catch (e) {
		if (a = e, e instanceof bt) throw e;
		n < r && await new Promise((e) => setTimeout(e, i * (n + 1)));
	}
	throw a;
}
function St(e) {
	return {
		get(t, n = {}, r = {}) {
			return xt(H(e, t, n), { method: "GET" }, r);
		},
		post(t, n = {}, r = {}) {
			let { headers: i = {}, ...a } = r;
			return xt(H(e, t), {
				method: "POST",
				headers: {
					"Content-Type": "application/json",
					...i
				},
				body: JSON.stringify(n)
			}, a);
		},
		delete(t) {
			return xt(H(e, t), { method: "DELETE" }, { maxRetries: 0 });
		},
		upload(t, n, r) {
			return yt(H(e, t), n, r);
		}
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/state-machine.js
function Ct() {
	return {
		currentStep: 0,
		cart: [],
		activeItemIndex: 0,
		customer: {
			name: "",
			email: "",
			phone: "",
			phoneCountry: "",
			notes: "",
			website: ""
		},
		coupon: null,
		paymentMethod: null,
		status: "idle",
		error: null,
		bookingResult: null
	};
}
function wt(e) {
	let t = Ct(), n = /* @__PURE__ */ new Set();
	function r() {
		n.forEach((e) => e(t));
	}
	return {
		getState() {
			return t;
		},
		subscribe(e) {
			return n.add(e), () => n.delete(e);
		},
		nextStep() {
			t.currentStep < e - 1 && (t = {
				...t,
				currentStep: t.currentStep + 1
			}, r());
		},
		prevStep() {
			t.currentStep > 0 && (t = {
				...t,
				currentStep: t.currentStep - 1
			}, r());
		},
		goToStep(n) {
			n >= 0 && n < e && (t = {
				...t,
				currentStep: n
			}, r());
		},
		addCartItem(e) {
			let n = [...t.cart, {
				...e,
				capacity: e.capacity || 1
			}];
			t = {
				...t,
				cart: n,
				activeItemIndex: n.length - 1
			}, r();
		},
		updateCartItem(e, n) {
			let i = t.cart.map((t, r) => r === e ? {
				...t,
				...n
			} : t);
			t = {
				...t,
				cart: i
			}, r();
		},
		removeCartItem(e) {
			let n = t.cart.filter((t, n) => n !== e), i = e < t.activeItemIndex ? t.activeItemIndex - 1 : t.activeItemIndex, a = Math.min(i, Math.max(0, n.length - 1));
			t = {
				...t,
				cart: n,
				activeItemIndex: a
			}, r();
		},
		setActiveItem(e) {
			t = {
				...t,
				activeItemIndex: e
			}, r();
		},
		setCustomer(e) {
			t = {
				...t,
				customer: {
					...t.customer,
					...e
				}
			}, r();
		},
		setCoupon(e) {
			t = {
				...t,
				coupon: e
			}, r();
		},
		setPaymentMethod(e) {
			t = {
				...t,
				paymentMethod: e
			}, r();
		},
		setStatus(e, n = null) {
			t = {
				...t,
				status: e,
				error: n
			}, r();
		},
		setBookingResult(e) {
			t = {
				...t,
				bookingResult: e
			}, r();
		},
		reset() {
			t = Ct(), r();
		}
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/own-terms.js
function Tt(e, t) {
	return e?.employee_overrides?.find((e) => e.employee_id === t);
}
function Et(e, t) {
	return Tt(e, t)?.price ?? e?.price;
}
function Dt(e, t) {
	let n = (n, r) => {
		let i = t.filter((t) => e.employees?.includes(t.id)), a = i.length > 0 ? i.map((t) => Number(Tt(e, t.id)?.[n] ?? r)) : [Number(r)], [o, s] = [Math.min(...a), Math.max(...a)];
		return o === s ? [o] : [o, s];
	};
	return {
		prices: n("price", e.price),
		minutes: n("duration_minutes", e.duration_minutes ?? e.duration)
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/cart.js
function Ot(e) {
	return e.filter((e) => e.serviceId);
}
function kt(e) {
	return !!(e?.serviceId && e.date && e.time);
}
function At(e, t = null) {
	if (e?.capacity_mode !== "group") return {
		min: 1,
		max: 1
	};
	let n = (t || !e.employees?.length ? [t] : e.employees).map((t) => {
		let n = Tt(e, t);
		return [n?.min_capacity ?? e.min_capacity ?? 1, n?.max_capacity ?? e.max_capacity ?? 1];
	});
	return {
		min: Math.min(...n.map(([e]) => e)),
		max: Math.max(...n.map(([, e]) => e))
	};
}
function jt(e, t, n = 1) {
	let { min: r, max: i } = At(e, t);
	return Math.min(Math.max(n, r), i);
}
function Mt(e, t = null) {
	return {
		serviceId: e.id,
		price: Et(e, t),
		perPerson: e.multiply_price !== !1,
		capacity: At(e, t).min
	};
}
function Nt(e, t) {
	return k(O("%1$s: %2$s", "minpin"), e?.quantity_label || O("People", "minpin"), t);
}
var Pt = 6e4, U = (e) => new Date(e).getTime();
function Ft(e, t, n, r, i = 1) {
	let a = (e) => [(e?.buffer_before_minutes || 0) * Pt, (e?.buffer_after_minutes || 0) * Pt], o = At(t, e.employeeId);
	if (i < o.min || i > o.max) return !1;
	let [s, c] = a(t), l = 0;
	for (let i of n) {
		if ((i.employeeId || i.slotEmployeeId) !== e.employeeId) continue;
		let [n, o] = a(r.find((e) => e.id === i.serviceId));
		if (U(e.startGmt) - s < U(i.endGmt) + o && U(i.startGmt) - n < U(e.endGmt) + c) {
			if (!(t?.capacity_mode === "group" && i.serviceId === t.id && i.slotLocationId === e.locationId && U(i.startGmt) === U(e.startGmt) && U(i.endGmt) === U(e.endGmt))) return !1;
			l += i.capacity || 1;
		}
	}
	return l + i <= (e.seatsAvailable ?? 1);
}
function It(e) {
	let t = e.filter(kt).sort((e, t) => U(e.startGmt) - U(t.startGmt));
	for (let e = 1; e < t.length; e += 1) {
		let n = t.slice(0, e).find((n) => U(t[e].startGmt) < U(n.endGmt));
		if (n) return [n, t[e]];
	}
	return null;
}
//#endregion
//#region src/Frontend/AppointmentForm/core/price-calculator.js
var Lt = {
	USD: "$",
	EUR: "€",
	GBP: "£",
	RUB: "₽",
	UAH: "₴",
	JPY: "¥",
	CNY: "¥",
	KRW: "₩",
	INR: "₹",
	BRL: "R$"
}, Rt = (e) => Math.round(parseFloat(e.price || "0") * 100) * (e.perPerson === !1 ? 1 : e.capacity || 1);
function zt(e) {
	return e.price == null ? null : (Rt(e) / 100).toFixed(2);
}
function Bt(e, t, n = []) {
	let r = 0, i = 0, a = 0, o = t?.type === "fixed" ? Math.round(t.amount * 100) : 0;
	return e.forEach((e, s) => {
		let c = Rt(e), l = 0;
		t && t.covers?.[s] !== !1 && (t.type === "percentage" ? l = Math.floor(c * t.amount / 100 + 1e-6) : t.type === "fixed" && (l = Math.min(c, o))), o -= l, r += l, i += c - l, a += Vt(n.find((t) => t.id === e.serviceId)?.deposit, c - l) || c - l;
	}), {
		discount: (r / 100).toFixed(2),
		total: (i / 100).toFixed(2),
		payNow: (a / 100).toFixed(2)
	};
}
function Vt(e, t) {
	if (!e) return 0;
	let n = parseFloat(e.amount);
	return e.type === "percentage" ? Math.floor(t * n / 100 + 1e-6) : Math.min(t, Math.round(n * 100));
}
function Ht(e, t) {
	return Bt(e, t).total;
}
function Ut(e, t) {
	return k(O("Deposit %s", "minpin"), e.type === "percentage" ? `${parseFloat(e.amount)}%` : Gt(e.amount, t));
}
function Wt(e, t) {
	let n = parseFloat(e);
	return Number.isNaN(n) ? "—" : n === 0 ? O("Free", "minpin") : Gt(e, t);
}
function Gt(e, t) {
	let n = parseFloat(e), r = t.number_of_decimals ?? 2, i = t.decimal_separator ?? ".", a = t.thousand_separator ?? ",", o = a === " " ? "\xA0" : a, s = t.currency_symbol || Lt[t.currency] || t.currency, [c, l] = n.toFixed(r).split("."), u = c.replace(/\B(?=(\d{3})+(?!\d))/g, o) + (r > 0 ? i + l : "");
	switch (t.currency_position) {
		case "after": return `${u}${s}`;
		case "before_with_space": return `${s} ${u}`;
		case "after_with_space": return `${u} ${s}`;
		default: return `${s}${u}`;
	}
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useBookingState.js
function Kt(e) {
	let t = wt(e), n = V(t.getState());
	t.subscribe((e) => {
		n.value = e;
	});
	let r = tt(() => n.value.currentStep), i = tt(() => n.value.cart), a = tt(() => n.value.activeItemIndex), o = tt(() => n.value.customer), s = tt(() => n.value.coupon), c = tt(() => n.value.status), l = tt(() => n.value.error), u = tt(() => n.value.bookingResult);
	return {
		state: n,
		currentStep: r,
		cart: i,
		activeIndex: a,
		customer: o,
		coupon: s,
		status: c,
		error: l,
		totalPrice: tt(() => Ht(Ot(i.value), s.value)),
		bookingResult: u,
		actions: {
			nextStep: () => t.nextStep(),
			prevStep: () => t.prevStep(),
			goToStep: (e) => t.goToStep(e),
			addCartItem: (e) => t.addCartItem(e),
			updateCartItem: (e, n) => t.updateCartItem(e, n),
			removeCartItem: (e) => t.removeCartItem(e),
			setActiveItem: (e) => t.setActiveItem(e),
			setCustomer: (e) => t.setCustomer(e),
			setCoupon: (e) => t.setCoupon(e),
			setPaymentMethod: (e) => t.setPaymentMethod(e),
			setStatus: (e, n) => t.setStatus(e, n),
			setBookingResult: (e) => t.setBookingResult(e),
			reset: () => t.reset()
		}
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/view.js
var qt = {
	choices: "dropdown",
	calendar: "week"
}, Jt = {
	look: "clean",
	layout: "steps",
	density: "regular",
	service_view: "list",
	choices: "cards",
	calendar: "month",
	open: "page"
};
function Yt(e = {}) {
	return {
		...Jt,
		...e.density === "compact" ? qt : {},
		...e
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/form-engine.js
var Xt = {
	service_selection: [],
	employee_selection: ["service_selection"],
	location_selection: ["service_selection"],
	date_time: ["service_selection"],
	customer_info: [],
	coupon: ["service_selection"],
	payment: [
		"service_selection",
		"date_time",
		"customer_info"
	],
	confirmation: [
		"service_selection",
		"date_time",
		"customer_info"
	]
}, Zt = {
	version: 1,
	mode: "wizard",
	steps: [
		{
			id: "step_1",
			title: O("Choose Service", "minpin"),
			fieldGroups: ["service_selection"]
		},
		{
			id: "step_2",
			title: O("Date & Time", "minpin"),
			fieldGroups: ["date_time"]
		},
		{
			id: "step_3",
			title: O("Your Details", "minpin"),
			fieldGroups: ["customer_info"]
		},
		{
			id: "step_4",
			title: O("Confirm", "minpin"),
			fieldGroups: ["confirmation"]
		}
	]
};
function Qt(e) {
	try {
		let t = JSON.parse(e);
		return {
			layout: t.layout || Zt,
			prefills: t.prefills || {},
			labels: t.labels || {},
			hidesCategory: t.hide_category === !0,
			view: Yt(t.view)
		};
	} catch {
		return {
			layout: Zt,
			prefills: {},
			labels: {},
			hidesCategory: !1,
			view: Yt()
		};
	}
}
function $t(e, t = {}, n = {}) {
	let { employees: r = [], locations: i = [] } = t, a = /* @__PURE__ */ new Set();
	r.length <= 1 && a.add("employee_selection"), i.length <= 1 && a.add("location_selection");
	let o = new Set(["customer_info"]);
	n.selectedServiceId && o.add("service_selection"), n.selectedDateTime && o.add("date_time"), n.customerInfoFilled && o.add("customer_info");
	let s = [];
	for (let [e, t] of Object.entries(Xt)) t.length > 0 && !t.every((e) => o.has(e)) && s.push(e);
	let c = e.steps.map((e) => ({
		...e,
		fieldGroups: e.fieldGroups.filter((e) => !a.has(e))
	})).filter((e) => e.fieldGroups.length > 0);
	return {
		...e,
		steps: c,
		disabledGroups: s
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useFormLayout.js
function en(e) {
	let { layout: t, prefills: n, labels: r, hidesCategory: i, view: a } = Qt(e.getAttribute("data-config") || "{}"), o = V(t), s = V(n), c = V({
		employees: [],
		locations: []
	}), l = V({});
	return {
		labels: r,
		hidesCategory: i,
		view: a,
		layout: o,
		prefills: s,
		catalogData: c,
		selectionState: l,
		effectiveLayout: tt(() => $t(o.value, c.value, l.value))
	};
}
function tn() {
	let e = document.getElementById("minpin-appointment-form-shared");
	if (!e) return {
		restBase: "",
		settings: {},
		i18n: {}
	};
	try {
		return JSON.parse(e.textContent);
	} catch {
		return {
			restBase: "",
			settings: {},
			i18n: {}
		};
	}
}
//#endregion
//#region src/Frontend/AppointmentForm/core/errors.js
function nn(e) {
	return e?.status || e?.forVisitor ? e.message : O("Could not reach the server. Please check your connection and try again.", "minpin");
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useServices.js
function rn(e) {
	let t = V([]), n = V([]), r = V([]), i = V({}), a = V(!1), o = V(null);
	async function s() {
		a.value = !0, o.value = null;
		let s = {
			per_page: 100,
			orderby: "sort_order",
			order: "asc"
		};
		try {
			let [a, o, c, l] = await Promise.all([
				e.get("/services", {
					status: "active",
					...s
				}),
				e.get("/employees", s),
				e.get("/locations", s),
				e.get("/employee-locations")
			]);
			t.value = a.filter((e) => e.employees?.length !== 0), n.value = o, r.value = c, i.value = Object.fromEntries(l.map((e) => [e.employee_id, e.location_ids]));
		} catch (e) {
			o.value = nn(e);
		} finally {
			a.value = !1;
		}
	}
	return {
		services: t,
		employees: n,
		locations: r,
		employeeLocations: i,
		loading: a,
		error: o,
		fetchAll: s
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useAvailability.js
function an(e, t) {
	let n = new Date(e), r = {
		year: "numeric",
		month: "2-digit",
		day: "2-digit",
		hour: "2-digit",
		minute: "2-digit",
		hourCycle: "h23"
	}, i;
	try {
		i = new Intl.DateTimeFormat("en-US", {
			timeZone: t,
			...r
		}).formatToParts(n);
	} catch {
		i = new Intl.DateTimeFormat("en-US", {
			timeZone: "UTC",
			...r
		}).formatToParts(n);
	}
	let a = (e) => i.find((t) => t.type === e)?.value;
	return {
		date: `${a("year")}-${a("month")}-${a("day")}`,
		time: `${a("hour")}:${a("minute")}`
	};
}
function on(e, t = /* @__PURE__ */ new Date()) {
	return an(t.toISOString(), e).date;
}
function sn(e, t, n) {
	return new Date(Date.UTC(e, t, n)).toISOString().slice(0, 10);
}
function cn(e, t) {
	return {
		dateFrom: sn(e, t, 1),
		dateTo: sn(e, t + 1, 1)
	};
}
function ln(e) {
	let [t, n, r] = e.split("-").map(Number);
	return {
		dateFrom: e,
		dateTo: sn(t, n - 1, r + 1)
	};
}
function un(e) {
	let [t, n, r] = e.split("-").map(Number), [i, a] = sn(t, n - 1, r + 30).split("-").map(Number);
	return {
		dateFrom: e,
		dateTo: sn(i, a, 1)
	};
}
function dn(e) {
	let t = V([]), n = V("UTC"), r = V(!1), i = V(null), a = /* @__PURE__ */ new Map(), o = null, s = 0, c = 0, l = /* @__PURE__ */ new Set(), u = /* @__PURE__ */ new Map();
	function d(e, n, r) {
		t.value = [...t.value.filter((t) => t.date < e || t.date >= n), ...r];
	}
	function f() {
		o = null, s += 1, c = 0, l.clear(), u.clear(), a.clear(), i.value = null, r.value = !1, t.value = [];
	}
	async function p({ serviceId: f, employeeId: p, locationId: m, dateFrom: h, dateTo: g }) {
		if (!f || !h || !g) return;
		let _ = `${f}-${p || 0}-${m || 0}`;
		_ !== o && (o = _, s += 1, c = 0, l.clear(), u.clear(), i.value = null, r.value = !1, t.value = []);
		let v = `${_}-${h}-${g}`;
		if (l.has(v)) return;
		if (u.delete(v), u.size === 0 && (i.value = null), a.has(v)) {
			let e = a.get(v);
			d(h, g, e.slots), n.value = e.timezone;
			return;
		}
		let y = s;
		c += 1, l.add(v), r.value = !0;
		try {
			let t = {
				service_id: f,
				from: h,
				to: g
			};
			p && (t.employee_id = p), m && (t.location_id = m);
			let r = await e.get("/availability", t, {});
			if (y !== s) return;
			let i = r.timezone || "UTC", o = (Array.isArray(r.slots) ? r.slots : []).map((e) => {
				let { date: t, time: n } = an(e.start_gmt, i);
				return {
					date: t,
					time: n,
					startGmt: e.start_gmt,
					endGmt: e.end_gmt,
					employeeId: e.employee_id,
					locationId: e.location_id,
					seatsAvailable: e.seats_available,
					price: e.price
				};
			});
			a.set(v, {
				slots: o,
				timezone: i
			}), d(h, g, o), n.value = i;
		} catch (e) {
			y === s && (u.set(v, {
				serviceId: f,
				employeeId: p,
				locationId: m,
				dateFrom: h,
				dateTo: g
			}), i.value = nn(e));
		} finally {
			y === s && (l.delete(v), --c, r.value = c > 0);
		}
	}
	function m() {
		return Promise.all([...u.values()].map(p));
	}
	function h(e = () => !0) {
		let n = new Set(t.value.filter(e).map((e) => e.date));
		return Array.from(n).sort();
	}
	function g(e, n = () => !0) {
		let r = t.value.filter((t) => t.date === e && n(t)).sort((e, t) => e.time.localeCompare(t.time) || (Number(e.price) || 0) - (Number(t.price) || 0)), i = /* @__PURE__ */ new Set(), a = [];
		for (let e of r) i.has(e.time) || (i.add(e.time), a.push(e));
		return a;
	}
	function _() {
		a.clear();
	}
	return {
		slots: t,
		timezone: n,
		loading: r,
		error: i,
		fetchSlots: p,
		retry: m,
		reset: f,
		clearCache: _,
		getDatesWithSlots: h,
		getSlotsForDate: g
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useCoupon.js
var fn = 400;
function pn(e) {
	return Ot(e).map((e) => ({
		serviceId: e.serviceId,
		date: e.date || null
	}));
}
function mn(e, t) {
	let n = pn(t);
	return e.checkedFor.length === n.length && n.every(({ serviceId: t, date: n }, r) => e.checkedFor[r].serviceId === t && (!n || e.checkedFor[r].date === n));
}
function hn(e, t) {
	if (t.length > 1) return {
		code: e,
		visits: t.map(({ serviceId: e, date: t }) => ({
			service_id: e,
			...t ? { date: t } : {}
		}))
	};
	let n = t[0]?.date;
	return {
		code: e,
		service_ids: t.map((e) => e.serviceId),
		...n ? { date: n } : {}
	};
}
function gn(e, t, n) {
	let [r, i] = M(null), a = F(0), o = t.coupon.value, s = t.cart.value, c = o !== null && !mn(o, s);
	async function l(n) {
		a.current += 1;
		let r = a.current, i = pn(t.cart.value), o = () => r !== a.current;
		try {
			let r = await e.post("/coupons/validate", hn(n, i));
			if (o()) return;
			t.actions.setCoupon({
				code: n,
				type: r.discount_type,
				amount: Number(r.discount),
				covers: r.covers,
				checkedFor: i
			});
		} catch (e) {
			if (!o()) throw e;
		}
	}
	function u(e) {
		return i(null), l(e);
	}
	function d() {
		a.current += 1, t.actions.setCoupon(null);
	}
	let f = JSON.stringify(pn(s));
	return P(() => {
		if (!c || !n) return;
		let { code: e } = o, r = setTimeout(() => {
			l(e).catch((n) => {
				JSON.stringify(pn(t.cart.value)) === f && (d(), i(k(O("Coupon %1$s was removed: %2$s", "minpin"), e, nn(n))));
			});
		}, fn);
		return () => clearTimeout(r);
	}, [
		c,
		n,
		f,
		o
	]), {
		coupon: o,
		checking: c,
		notice: r,
		apply: u,
		remove: d,
		clearNotice: () => i(null)
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/uuid.js
function _n() {
	if (typeof crypto < "u" && typeof crypto.randomUUID == "function") return crypto.randomUUID();
	let e = new Uint8Array(16);
	crypto.getRandomValues(e), e[6] = e[6] & 15 | 64, e[8] = e[8] & 63 | 128;
	let t = Array.from(e, (e) => e.toString(16).padStart(2, "0")).join("");
	return `${t.slice(0, 8)}-${t.slice(8, 12)}-${t.slice(12, 16)}-${t.slice(16, 20)}-${t.slice(20)}`;
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useSubmit.js
function vn(e) {
	let t = null;
	async function n(n, r, i, a, o) {
		let s = n.map((e) => {
			let t = {
				service_id: e.serviceId,
				start_gmt: e.startGmt,
				capacity: e.capacity || 1
			}, n = e.employeeId || e.slotEmployeeId, r = e.locationId || e.slotLocationId;
			return n && (t.employee_id = n), r && (t.location_id = r), t;
		}), c = (r.phone || "").trim(), l = {
			reservations: s,
			customer: {
				name: r.name,
				last_name: r.lastName || void 0,
				email: r.email,
				phone: c || void 0,
				phone_country: c && r.phoneCountry || void 0,
				notes: r.notes || void 0
			},
			website: r.website || ""
		};
		i && i.code && (l.coupon_code = i.code), r.createAccount && (l.create_account = !0), r.termsAccepted && (l.terms_accepted = !0), a && (l.form_fields = a);
		let u = JSON.stringify(l);
		t?.fingerprint !== u && (t = {
			fingerprint: u,
			key: _n()
		});
		let d = o ? {
			...l,
			bot_token: o
		} : l, f = await e.post("/bookings/public", d, { headers: { "Idempotency-Key": t.key } });
		return t = null, f;
	}
	return { submitBooking: n };
}
//#endregion
//#region src/Frontend/shared/attachedFiles.ts
var yn = 0;
function bn(e, t) {
	return t.split(",").some((t) => t.startsWith(".") && e.toLowerCase().endsWith(t));
}
function xn({ picked: e, field: t, attached: n, client: r, onChange: i, onProblem: a, onAttached: o }) {
	let s = t.file, c = s.max_files === 1, l = c ? 1 : s.max_files - n.length;
	for (let u of e) {
		if (!bn(u.name, s.accept)) {
			a("type", u);
			continue;
		}
		if (u.size > s.max_size) {
			a("size", u);
			continue;
		}
		if (l === 0) {
			a("count", u);
			return;
		}
		--l;
		let e = ++yn, d = (t) => i((n) => n.map((n) => n.id === e ? {
			...n,
			...t
		} : n)), f = new FormData();
		f.append("field", t.name), f.append("file", u);
		let { done: p, cancel: m } = r.upload(s.upload, f, (e) => d({ sent: e }));
		c && n.forEach((e) => Sn(e, s, r)), i((t) => [...c ? [] : t, {
			id: e,
			name: u.name,
			size: u.size,
			sent: 0,
			cancel: m
		}]), p.then(({ key: e }) => {
			d({
				sent: 1,
				key: String(e)
			}), o(u);
		}, ({ status: t, message: n }) => {
			i((t) => t.filter((t) => t.id !== e)), a(n === "" ? t === 413 ? "size" : "failed" : { message: n }, u);
		});
	}
}
function Sn(e, t, n) {
	e.key === void 0 ? e.cancel() : n.delete(`${t.upload}/${e.key}`).catch(() => {});
}
var Cn = (e) => Array.isArray(e) && e.some((e) => typeof e == "object" && e.key === void 0), wn = (e) => e.flatMap((e) => e.key ?? []);
function Tn(e, t) {
	let n = e / (1024 * 1024);
	return (n < 1 ? t.kb(String(Math.max(1, Math.round(e / 1024)))) : t.mb(String(n >= 10 ? Math.floor(n) : Math.floor(n * 10) / 10))).replace(" ", "\xA0");
}
//#endregion
//#region src/Frontend/shared/birthDate.ts
var En = {
	day: "bday-day",
	month: "bday-month",
	year: "bday-year"
};
function Dn(e) {
	let [t = "", n = "", r = ""] = typeof e == "string" ? e.split("-") : [];
	return {
		year: t,
		month: n,
		day: r
	};
}
function On(e, t, n) {
	let r = Dn(e);
	r[t] = n.replace(/\D/g, "").slice(0, t === "year" ? 4 : 2);
	let { year: i, month: a, day: o } = r;
	return i || a || o ? `${i}-${a}-${o}` : "";
}
function kn(e) {
	let { year: t, month: n, day: r } = Dn(e);
	if (!/^\d{4}$/.test(t) || !n || !r) return null;
	let i = `${t}-${n.padStart(2, "0")}-${r.padStart(2, "0")}`, a = /* @__PURE__ */ new Date(`${i}T00:00:00Z`);
	return !Number.isNaN(a.getTime()) && a.toISOString().slice(0, 10) === i && i >= "1900-01-01" && a.getTime() <= Date.now() ? i : null;
}
function An(e) {
	return new Intl.DateTimeFormat(e, {
		day: "numeric",
		month: "numeric",
		year: "numeric"
	}).formatToParts(0).map(({ type: e }) => e).filter((e) => e === "day" || e === "month" || e === "year");
}
function jn(e) {
	let t = new Intl.DateTimeFormat(e, {
		month: "long",
		timeZone: "UTC"
	});
	return Array.from({ length: 12 }, (e, n) => ({
		value: String(n + 1),
		label: t.format(Date.UTC(2024, n, 1))
	}));
}
//#endregion
//#region src/Frontend/AppointmentForm/core/validators.js
var Mn = /^[^\s@]+@[^\s@]+\.[^\s@]+$/, Nn = /^[+\d(][\d\s\-().]{6,}$/;
function Pn(e, t = {}) {
	let n = e === "" || e == null;
	return t.required && n ? t.type === "selection" ? O("Please make a selection", "minpin") : O("This field is required", "minpin") : n ? null : t.type === "selection" && t.required ? Number(e) > 0 ? null : O("Please make a selection", "minpin") : t.type === "email" && !Mn.test(String(e)) ? O("Invalid email address", "minpin") : t.type === "phone" && !Nn.test(String(e)) ? O("Invalid phone number", "minpin") : null;
}
//#endregion
//#region src/Frontend/AppointmentForm/core/addon-fields.js
var Fn = {
	digits: /^\d+$/,
	postcode: /^(?=.*\d)[A-Z\d][A-Z\d -]{1,8}[A-Z\d]$/i
}, In = (e) => e.type === "heading" || e.type === "paragraph", Ln = (e) => e === void 0 || e === !1 || e.length === 0 || typeof e == "string" && e.trim() === "";
function Rn(e, t) {
	return e.filter((e) => e.services.length === 0 || e.services.some((e) => t.includes(e)));
}
function zn(e, t) {
	if (Ln(t)) return e.required ? O("This field is required", "minpin") : null;
	switch (e.type) {
		case "number": return /^-?\d{1,15}([.,]\d{1,6})?$/.test(t.trim()) ? null : O("Enter a number", "minpin");
		case "phone": return Pn(t.trim(), { type: "phone" });
		case "email": return Pn(t.trim(), { type: "email" });
		case "birthdate": return kn(t) ? null : O("Enter a date of birth", "minpin");
		case "text":
		case "textarea": return t.trim().length > e.max_length ? k(O("Use at most %d characters", "minpin"), e.max_length) : /<[a-z/!?]/i.test(t) ? O("HTML tags are not allowed here", "minpin") : !e.format || Fn[e.format].test(t.trim()) ? null : e.format === "digits" ? O("Use digits only", "minpin") : O("Enter a postal code", "minpin");
		case "file": return Cn(t) ? O("Wait until the file is uploaded", "minpin") : null;
		default: return null;
	}
}
function Bn(e, t) {
	let n = {};
	for (let r of e) {
		let e = In(r) ? null : zn(r, t[r.name]);
		e && (n[r.name] = e);
	}
	return n;
}
function Vn(e, t) {
	return e === "file" ? wn(t) : e === "birthdate" ? kn(t) : t;
}
function Hn(e, t) {
	let n = e.filter((e) => !In(e) && !Ln(t[e.name]));
	return n.length > 0 ? Object.fromEntries(n.map(({ name: e, type: n }) => [e, Vn(n, t[e])])) : void 0;
}
//#endregion
//#region src/Frontend/AppointmentForm/core/booking-link.js
var Un = {
	serviceId: "minpin_service",
	employeeId: "minpin_employee",
	locationId: "minpin_location",
	categoryId: "minpin_category"
};
function Wn(e) {
	let t = new URLSearchParams(e);
	return Object.fromEntries(Object.entries(Un).filter(([, e]) => /^[1-9]\d{0,9}$/.test(t.get(e) ?? "")).map(([e, n]) => [e, Number(t.get(n))]));
}
var Gn = (e, t) => !t || !e || e.length === 0 || e.includes(t);
function Kn(e, { services: t, employees: n, employeeLocations: r }) {
	let i = n.filter((t) => (!e.employeeId || t.id === e.employeeId) && Gn(r[t.id], e.locationId));
	return t.filter((t) => (!e.serviceId || t.id === e.serviceId) && (!e.categoryId || t.category_id === e.categoryId) && Gn(t.locations, e.locationId) && i.some((e) => t.employees.includes(e.id)));
}
function qn(e, t) {
	let n = {
		serviceId: t.services,
		employeeId: t.employees,
		locationId: t.locations
	}, r = {};
	for (let i of Object.keys(Un)) {
		if (!e[i] || n[i] && !n[i].some((t) => t.id === e[i])) continue;
		let a = {
			...r,
			[i]: e[i]
		};
		Kn(a, t).length > 0 && Object.assign(r, a);
	}
	return Object.keys(r).length > 0 ? r : null;
}
function Jn(e) {
	let t = (t) => {
		if (t.defaultPrevented || t.button !== 0 || t.metaKey || t.ctrlKey || t.shiftKey || t.altKey) return;
		let n = t.target.closest?.("a[data-minpin-book]");
		n && e(Wn(n.search)) && t.preventDefault();
	};
	return document.addEventListener("click", t), () => document.removeEventListener("click", t);
}
//#endregion
//#region src/Frontend/AppointmentForm/core/preview.js
var Yn = 864e5, Xn = {
	"/services": [{
		id: 1,
		name: O("First visit", "minpin"),
		price: "30.00",
		duration_minutes: 45,
		employees: [1, 2],
		locations: []
	}, {
		id: 2,
		name: O("Regular visit", "minpin"),
		price: "45.00",
		duration_minutes: 60,
		employees: [1, 2],
		locations: []
	}],
	"/employees": [{
		id: 1,
		name: "Anna"
	}, {
		id: 2,
		name: "Marco"
	}],
	"/locations": [],
	"/employee-locations": []
}, Zn = (e) => ({
	...e ? {
		name: "Anna",
		lastName: "Smith"
	} : { name: "Anna Smith" },
	email: "anna@example.com",
	phone: "+1 202 555 0143"
});
function Qn({ from: e, to: t, employee_id: n, location_id: r }) {
	let i = [], a = Math.max(Date.parse(`${e}T00:00:00Z`), Math.floor(Date.now() / Yn) * Yn + Yn);
	for (let e = a; e < Date.parse(`${t}T00:00:00Z`); e += Yn) if (new Date(e).getUTCDay() !== 0) for (let t = 18; t < 36; t += 1) t % 5 != 1 && i.push({
		start_gmt: new Date(e + t * 18e5).toISOString(),
		end_gmt: new Date(e + t * 18e5 + 36e5).toISOString(),
		employee_id: n || 1,
		location_id: r || 1,
		seats_available: 99
	});
	return {
		timezone: "UTC",
		slots: i
	};
}
function $n(e) {
	let t = null;
	return {
		async get(n, r = {}) {
			if (n === "/availability") return Qn(r);
			if (!Object.hasOwn(Xn, n)) throw Error(O("This is a preview.", "minpin"));
			let i = e.get(n, r).catch(() => []);
			return n === "/services" && (t = i), (await t)?.length === 0 ? Xn[n] : i;
		},
		async post(e) {
			if (e === "/bookings/public") return {
				uid: "preview",
				status: "confirmed"
			};
			throw Error(O("This is a preview.", "minpin"));
		}
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/payment-return.js
var er = "minpin_payment", tr = (e) => `minpin-payment-${e}`, nr = 168 * 3600 * 1e3, rr = /* @__PURE__ */ new Map();
function ir(e, t) {
	try {
		for (let e of Object.keys(localStorage).filter((e) => e.startsWith(tr("")))) JSON.parse(localStorage.getItem(e))?.until > Date.now() || localStorage.removeItem(e);
		localStorage.setItem(tr(e), JSON.stringify({
			uid: t,
			until: Date.now() + nr,
			announced: rr.get(t)
		}));
	} catch {}
}
function ar(e) {
	try {
		for (let t of Object.keys(localStorage).filter((e) => e.startsWith(tr("")))) {
			let n = JSON.parse(localStorage.getItem(t));
			n?.uid === e && localStorage.setItem(t, JSON.stringify({
				...n,
				announced: rr.get(e)
			}));
		}
	} catch {}
}
var or = "minpinPaymentLeft";
function sr(e) {
	window.history.replaceState({
		...window.history.state,
		[or]: String(e)
	}, "");
}
function cr() {
	if (window.history.state?.[or] === void 0) return;
	let { [or]: e, ...t } = window.history.state;
	window.history.replaceState(t, "");
}
function lr() {
	let e = new URLSearchParams(window.location.search).get(er), t = e === null, n = String((t ? window.history.state?.[or] : e) ?? "");
	if (!/^\d{1,20}$/.test(n)) return null;
	let r = null;
	try {
		let e = JSON.parse(localStorage.getItem(tr(n)));
		r = e?.uid, Array.isArray(e?.announced?.told) && !rr.has(r) && rr.set(r, e.announced);
	} catch {}
	return r = /^[a-f0-9]{32}$/.test(r || "") ? r : null, t && !r ? null : {
		id: n,
		uid: r,
		left: t
	};
}
function ur(e) {
	try {
		localStorage.removeItem(tr(e));
	} catch {}
	cr();
	let t = new URL(window.location.href);
	t.searchParams.delete(er), window.history.replaceState(window.history.state, "", t);
}
//#endregion
//#region src/Frontend/AppointmentForm/core/form-events.js
var dr = "minpin:form-step";
function fr(e, t, n, r) {
	let i = e.capacity || 1, a = n && {
		...n,
		covers: [n.covers?.[t]]
	};
	return {
		id: e.serviceId,
		name: r.find((t) => t.id === e.serviceId)?.name || "",
		price: Number(Ht([e], a)) / i,
		quantity: i
	};
}
function pr({ element: e, currency: t = "" }) {
	let n = /* @__PURE__ */ new Set(), r = (n, r) => e.dispatchEvent(new CustomEvent(dr, {
		bubbles: !0,
		detail: JSON.parse(JSON.stringify({
			step: n,
			currency: t,
			...r
		}))
	}));
	function i(e, t = {}, i = "") {
		n.has(`${e}:${i}`) || (n.add(`${e}:${i}`), r(e, t));
	}
	function a(e, t, n = {}) {
		let i = rr.get(e);
		if (!i || i.told.includes(t)) return;
		i.told.push(t), ar(e);
		let { operation: a, value: o, services: s } = i;
		r(t, {
			operation: a,
			value: o,
			services: s,
			...n
		});
	}
	return {
		restart: () => n.clear(),
		shown: (e) => i("shown", { services: e.map(({ id: e, name: t, price: n }) => ({
			id: e,
			name: t,
			price: Number(n) || 0,
			quantity: 1
		})) }),
		cart(e, t, n) {
			let r = {};
			e.forEach((e, a) => {
				if (!e.serviceId) return;
				r[e.serviceId] = (r[e.serviceId] || 0) + 1;
				let o = `${e.serviceId}:${r[e.serviceId]}`, s = fr(e, a, t, n), c = {
					value: s.price * s.quantity,
					services: [s]
				};
				i("service_selected", c, o), e.time && i("time_selected", c, o);
			});
		},
		detailsStarted: (e, t, n, r) => i("details_started", {
			value: Number(r),
			services: e.flatMap((e, r) => e.serviceId ? [fr(e, r, t, n)] : [])
		}),
		booked(e, t, n, r) {
			if (e?.uid) {
				if (!rr.has(e.uid)) {
					let i = t.map((e, t) => fr(e, t, n, r)), a = e.totals?.total ?? Ht(t, n);
					rr.set(e.uid, {
						operation: e.operation || _n(),
						value: Number(a),
						services: i,
						told: []
					});
				}
				a(e.uid, "booked", { awaits_payment: e.payment?.required === !0 });
			}
		},
		paymentStarted: (e) => a(e, "payment_started"),
		paid: (e) => a(e, "paid"),
		paymentFailed: (e) => a(e, "error", { at: "payment" }),
		failed: (e) => i("error", { at: e }, e)
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/contact-fields.js
var mr = (e, t) => ({
	name: e,
	label: "",
	placeholder: "",
	required: t
}), hr = [
	mr("name", !0),
	mr("email", !0),
	mr("phone", !1),
	mr("notes", !1)
], gr = (e) => e.some(({ name: e }) => e === "phone") ? e.map((e) => e.name === "phone" ? {
	...e,
	required: !0
} : e) : [...e, mr("phone", !0)], _r = (e, t) => t[e === "last_name" ? "lastName" : e] || "", vr = (e, t) => e.every(({ name: e, required: n }) => !n || _r(e, t).trim() !== ""), yr = ({ name: e, lastName: t }) => `${e} ${t || ""}`.trim(), br = 4;
function xr({ phone: e, phoneCountry: t }, n = {}) {
	let r = (e || "").trim(), i = n[t];
	return r && i && !r.startsWith("+") ? `${i} ${r}` : r;
}
function Sr(e, t = {}) {
	let n = xr(e, t), r = t[e.phoneCountry];
	return r && n.startsWith(r) && n.slice(r.length).replace(/\D/g, "").length < br ? O("Invalid phone number", "minpin") : Pn(n, { type: "phone" });
}
function Cr(e, t, n) {
	let r = `+${e.replace(/\D/g, "")}`;
	if (t[n] && r.startsWith(t[n])) return n;
	let i = "";
	for (let [e, n] of Object.entries(t)) r.startsWith(n) && n.length > (t[i] || "").length && (i = e);
	return i || n;
}
//#endregion
//#region src/Frontend/AppointmentForm/core/payment-flow.js
function wr(e) {
	async function t(t, n = "", r = !1) {
		return e.post(`/bookings/public/${t}/payment-token`, {
			gateway_hint: n,
			...r ? { in_full: !0 } : {}
		});
	}
	async function n(t, n, r = {}) {
		return e.post("/payments/intent", {
			token: t,
			gateway: n,
			...r
		});
	}
	async function r(t, n) {
		return e.post("/payments/capture", {
			booking_uid: t,
			gateway_intent_id: n
		});
	}
	return {
		fetchPaymentToken: t,
		createPaymentIntent: n,
		capturePayment: r
	};
}
//#endregion
//#region src/Frontend/AppointmentForm/core/time.js
function Tr(e, { time_format: t = "H:i", meridiem: n = {} } = {}) {
	let [r, i] = e.split(":"), a = Number(r), o = a < 12 ? "am" : "pm", s = a % 12 || 12, c = {
		a: n[o] ?? o,
		A: n[o.toUpperCase()] ?? o.toUpperCase(),
		g: s,
		h: String(s).padStart(2, "0"),
		G: a,
		H: r,
		i,
		s: "00"
	};
	return t.replace(/\\(.)|[aAgGhHis]/g, (e, t) => t ?? c[e]);
}
function Er(e, t, n) {
	let r = (e) => Tr(e, n).replaceAll(" ", "\xA0");
	return n?.show_end_time && t ? `${r(e)} – ${r(t)}` : r(e);
}
var Dr = {
	split: "baf-payment-split-split",
	row: "baf-payment-split-row"
}, Or = 0;
Array.isArray;
function W(e, n, r, i, a, o) {
	n ||= {};
	var s, c, l = n;
	if ("ref" in l) for (c in l = {}, n) c == "ref" ? s = n[c] : l[c] = n[c];
	var u = {
		type: e,
		props: l,
		key: r,
		ref: s,
		__k: null,
		__: null,
		__b: 0,
		__e: null,
		__c: null,
		constructor: void 0,
		__v: --Or,
		__i: -1,
		__u: 0,
		__source: a,
		__self: o
	};
	if (typeof e == "function" && (s = e.defaultProps)) for (c in s) l[c] === void 0 && (l[c] = s[c]);
	return t.vnode && t.vnode(u), u;
}
//#endregion
//#region src/Frontend/AppointmentForm/components/PaymentSplit.jsx
function kr({ now: e, total: t, settings: n, showTotal: r = !1 }) {
	let i = parseFloat(t) - parseFloat(e);
	if (!(i > 0)) return null;
	let a = [
		[O("Pay now", "minpin"), e],
		[O("Pay at the visit", "minpin"), i.toFixed(2)],
		...r ? [[O("Total", "minpin"), t]] : []
	];
	return /* @__PURE__ */ W("dl", {
		class: Dr.split,
		children: a.map(([e, t]) => /* @__PURE__ */ W("div", {
			class: Dr.row,
			children: [/* @__PURE__ */ W("dt", { children: e }), /* @__PURE__ */ W("dd", { children: Gt(t, n) })]
		}, e))
	});
}
var G = {
	root: "baf-appointment-form-root",
	frame: "baf-appointment-form-frame",
	title: "baf-appointment-form-title",
	adding: "baf-appointment-form-adding",
	error: "baf-appointment-form-error",
	errorText: "baf-appointment-form-errorText",
	success: "baf-appointment-form-success",
	successIcon: "baf-appointment-form-successIcon",
	paymentBox: "baf-appointment-form-paymentBox",
	successTitle: "baf-appointment-form-successTitle",
	successMeta: "baf-appointment-form-successMeta",
	payChoice: "baf-appointment-form-payChoice",
	payOption: "baf-appointment-form-payOption",
	payText: "baf-appointment-form-payText",
	payHow: "baf-appointment-form-payHow",
	paypalButton: "baf-appointment-form-paypalButton"
}, Ar = [
	"cancelled",
	"failed",
	"refunded",
	"no-show"
];
function jr({ apiClient: e, uid: t, onDone: n, onFailed: r, left: i = !1, setPhase: a, pollDelay: o, pollTimes: s }) {
	let c = F(!0);
	P(() => () => {
		c.current = !1;
	}, []);
	async function l() {
		a("waiting");
		for (let l = 0; l < s && c.current; l++) {
			let s = await e.get(`/bookings/public/${t}`).catch(() => null);
			if (!c.current) return;
			if (s && Ar.includes(s.status)) {
				a("closed");
				return;
			}
			if (s && !s.payment?.required) {
				n(s.status);
				return;
			}
			if (s && r && (i || s.payment.failed)) {
				r(s);
				return;
			}
			await new Promise((e) => {
				setTimeout(e, o);
			});
		}
		c.current && a("processing");
	}
	return {
		alive: c,
		waitForServer: l
	};
}
function Mr({ phase: e }) {
	return /* @__PURE__ */ W("div", {
		role: "status",
		children: [/* @__PURE__ */ W("div", {
			class: G.successTitle,
			children: O(e === "closed" ? "Booking no longer active" : "Checking your payment", "minpin")
		}), /* @__PURE__ */ W("p", {
			class: G.successMeta,
			children: O(e === "closed" ? "This booking is no longer active. If you have paid, please contact us and we will sort it out." : "Your payment is still being processed. We’ll email you once the booking is confirmed. Please don’t pay again.", "minpin")
		})]
	});
}
function Nr({ due: e, paying: t, settings: n }) {
	return /* @__PURE__ */ W(b, { children: [
		/* @__PURE__ */ W("div", {
			class: G.successTitle,
			children: O("Pay for your booking", "minpin")
		}),
		e?.due_gmt && !t && /* @__PURE__ */ W("p", {
			class: G.successMeta,
			children: k(O("We are holding your time until %s.", "minpin"), Tr(new Date(e.due_gmt).toLocaleTimeString("en-GB", {
				hour: "2-digit",
				minute: "2-digit",
				hourCycle: "h23"
			}), n))
		}),
		e?.total && /* @__PURE__ */ W(kr, {
			now: e.amount_due,
			total: e.total,
			settings: n,
			showTotal: !0
		})
	] });
}
var K = {
	btn: "baf-ui-btn",
	btnPrimary: "baf-ui-btnPrimary",
	btnSecondary: "baf-ui-btnSecondary",
	input: "baf-ui-input",
	inputError: "baf-ui-inputError",
	phone: "baf-ui-phone",
	phoneCode: "baf-ui-phoneCode",
	stepper: "baf-ui-stepper",
	stepperLabel: "baf-ui-stepperLabel",
	stepperValue: "baf-ui-stepperValue",
	stepperButton: "baf-ui-stepperButton",
	fieldGroup: "baf-ui-fieldGroup",
	label: "baf-ui-label",
	errorText: "baf-ui-errorText",
	spinner: "baf-ui-spinner",
	bafSpin: "baf-ui-bafSpin",
	spinnerCenter: "baf-ui-spinnerCenter",
	required: "baf-ui-required",
	link: "baf-ui-link"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Button.jsx
function q({ variant: e = "primary", children: t, className: n = "", ...r }) {
	return /* @__PURE__ */ W("button", {
		class: [
			K.btn,
			e === "secondary" ? K.btnSecondary : K.btnPrimary,
			n
		].filter(Boolean).join(" "),
		...r,
		children: t
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Spinner.jsx
function Pr({ center: e = !1 }) {
	return e ? /* @__PURE__ */ W("div", {
		class: K.spinnerCenter,
		children: /* @__PURE__ */ W("div", { class: K.spinner })
	}) : /* @__PURE__ */ W("div", { class: K.spinner });
}
//#endregion
//#region src/Frontend/AppointmentForm/components/OnlinePayment.jsx
var Fr = "https://js.stripe.com/v3/", Ir = null;
function Lr() {
	return window.Stripe ? Promise.resolve(window.Stripe) : (Ir ??= new Promise((e, t) => {
		let n = document.createElement("script");
		n.src = Fr, n.onload = () => e(window.Stripe), n.onerror = () => {
			Ir = null, n.remove(), t(/* @__PURE__ */ Error("Stripe.js did not load"));
		}, document.head.appendChild(n);
	}), Ir);
}
function Rr(e) {
	let t = new URL(window.location.href);
	return t.searchParams.set(er, e), t.toString();
}
function zr() {
	let e = new URLSearchParams(window.location.search), t = lr();
	return t && !t.left && e.has("payment_intent") ? {
		uid: t.uid,
		failed: e.get("redirect_status") === "failed"
	} : null;
}
function Br() {
	let e = new URL(window.location.href);
	[
		"payment_intent",
		"payment_intent_client_secret",
		"redirect_status"
	].forEach((t) => e.searchParams.delete(t)), window.history.replaceState(window.history.state, "", e);
}
function Vr({ apiClient: e, uid: t, due: n, settings: r, onDone: i, onPhase: a, bare: o = !1, inFull: s = !1, returned: c = !1, pollDelay: l = 2e3, pollTimes: u = 20 }) {
	let [d, f] = M(c ? "waiting" : "loading"), [p, m] = M(null), [h, g] = M(0), _ = F(null), v = F(null), { alive: y, waitForServer: b } = jr({
		apiClient: e,
		uid: t,
		onDone: i,
		setPhase: f,
		pollDelay: l,
		pollTimes: u
	});
	P(() => {
		a?.(d);
	}, [d]), P(() => {
		if (c) {
			b();
			return;
		}
		let n = null, r = !0;
		return (async () => {
			try {
				let i = wr(e), { token: a } = await i.fetchPaymentToken(t, "stripe", s), { payment_id: o, gateway_payload: c } = await i.createPaymentIntent(a, "stripe"), l = await Lr();
				if (!r) return;
				let u = l(c.publishable_key), d = u.elements({ clientSecret: c.client_secret });
				n = d.create("payment"), n.mount(_.current), v.current = () => (ir(o, t), sr(o), u.confirmPayment({
					elements: d,
					redirect: "if_required",
					confirmParams: { return_url: Rr(o) }
				}).finally(cr)), f("ready");
			} catch (e) {
				if (!r) return;
				m(nn(e)), f("failed");
			}
		})(), () => {
			r = !1, n?.destroy();
		};
	}, [h]);
	async function x(e) {
		e.preventDefault(), m(null), f("paying");
		let t = await v.current().catch((e) => ({ error: { message: nn(e) } }));
		if (y.current) {
			if (t.error) {
				m(t.error.message || O("The payment did not go through. Please try again.", "minpin")), f("ready");
				return;
			}
			b();
		}
	}
	function S() {
		m(null), f("loading"), g(h + 1);
	}
	if (d === "processing" || d === "closed") return /* @__PURE__ */ W(Mr, { phase: d });
	let C = d === "paying" || d === "waiting";
	return /* @__PURE__ */ W("form", {
		onSubmit: x,
		"aria-busy": C,
		children: [
			!o && /* @__PURE__ */ W(Nr, {
				due: n,
				settings: r,
				paying: C
			}),
			p && /* @__PURE__ */ W("div", {
				class: G.error,
				role: "alert",
				children: p
			}),
			d === "loading" && /* @__PURE__ */ W(Pr, { center: !0 }),
			d === "waiting" && /* @__PURE__ */ W("p", {
				role: "status",
				children: O("Checking your payment…", "minpin")
			}),
			/* @__PURE__ */ W("div", {
				ref: _,
				class: G.paymentBox,
				hidden: d === "waiting" || d === "failed"
			}),
			d === "failed" && /* @__PURE__ */ W(q, {
				type: "button",
				variant: "secondary",
				onClick: S,
				children: O("Try again", "minpin")
			}),
			(d === "ready" || d === "paying") && /* @__PURE__ */ W(q, {
				type: "submit",
				disabled: C,
				children: C ? O("Processing…", "minpin") : k(O("Pay %s", "minpin"), Gt(n?.amount_due, r))
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/core/load-script.js
var Hr = /* @__PURE__ */ new Map();
function Ur(e, t) {
	return Hr.has(e) || Hr.set(e, new Promise((n, r) => {
		let i = document.createElement("script");
		i.async = !0, i.src = e;
		let a = setTimeout(() => i.onerror(), t);
		i.onload = () => {
			clearTimeout(a), n();
		}, i.onerror = () => {
			clearTimeout(a), Hr.delete(e), i.remove(), r(/* @__PURE__ */ Error(`The script did not load: ${e}`));
		}, document.head.appendChild(i);
	})), Hr.get(e);
}
function Wr(e) {
	Hr.delete(e);
}
//#endregion
//#region src/Frontend/AppointmentForm/components/AddonPayment.jsx
var Gr = [
	"minpin_payment_not_approved",
	"minpin_payment_unavailable",
	"minpin_rate_limited"
], Kr = (e) => e?.data?.outcome_unknown ?? (!e?.status || e.status >= 500 || ["minpin_idempotency_in_progress", "minpin_payment_in_progress"].includes(e.code)), qr = (e) => {
	let t = window.minpinPaymentGateways;
	return t && Object.hasOwn(t, e) && typeof t[e] == "function" ? t[e] : null;
};
async function Jr({ id: e, script_url: t }, n) {
	if (qr(e) || (await Ur(t, n), qr(e))) return qr(e);
	throw Wr(t), Error("The script did not register the payment method");
}
function Yr({ apiClient: e, uid: t, due: n, settings: r, gateway: i, customer: a = {}, onDone: o, onPhase: s, bare: c = !1, inFull: l = !1, pollDelay: u = 2e3, pollTimes: d = 20, patience: f = 2e4 }) {
	let [p, m] = M("loading"), [h, g] = M(null), [_, v] = M(0), y = F(null), { waitForServer: b } = jr({
		apiClient: e,
		uid: t,
		onDone: o,
		setPhase: m,
		pollDelay: u,
		pollTimes: d
	});
	P(() => {
		s?.(p);
	}, [p]), P(() => {
		let o = !0, s = !1, c = null, u = null, d = () => {
			try {
				u?.();
			} catch (e) {
				console.error(e);
			}
			u = null;
		}, p = wr(e), h = (e, t = null) => {
			!o || s || (g(t), m(e));
		}, _ = () => {
			!o || s || (s = !0, g(null), b());
		}, { script_url: v, ...x } = i, S = {
			gateway: x,
			uid: t,
			amount: n?.amount_due,
			currency: r?.currency,
			locale: ve,
			customer: {
				name: a.name || "",
				email: a.email || "",
				phone: a.phone || ""
			},
			async start(e) {
				let n = !1;
				try {
					let { token: r } = await p.fetchPaymentToken(t, i.id, l);
					n = e !== void 0;
					let a = await p.createPaymentIntent(r, i.id, {
						...n ? { payment_code: e } : {},
						return_page: window.location.href
					});
					return c = a.payment_id, {
						intentId: a.gateway_intent_id,
						data: a.gateway_payload
					};
				} catch (e) {
					throw n && Kr(e) && _(), Error(nn(e), { cause: e });
				}
			},
			busy: () => h("paying"),
			ready: (e) => h("ready", typeof e == "string" ? e : null),
			finish: _,
			leave(e) {
				if (!o || s) return;
				let n = new URL(e, window.location.href);
				if (n.protocol !== "https:" && n.origin !== window.location.origin) throw Error("The address to pay at must be https");
				ir(c, t), sr(c), h("paying");
				let r = document.createElement("a");
				r.href = n.href, r.rel = "noreferrer", document.body.append(r), r.click(), r.remove();
			},
			async capture(e) {
				if (!o || s) return;
				s = !0, g(null), m("waiting");
				let n = null;
				try {
					let { status: r } = await p.capturePayment(t, e);
					r === "failed" && (n = O("The payment did not go through. Please try again.", "minpin"));
				} catch (e) {
					Gr.includes(e?.code) && (n = O("Nothing was charged. Please try again in a minute.", "minpin"));
				}
				s = !1, n ? h("ready", n) : _();
			}
		}, C = (e) => {
			e.persisted && h("ready");
		};
		window.addEventListener("pageshow", C);
		let w = document.createElement("div");
		return (async () => {
			let e = null;
			try {
				let t = await Jr(i, f);
				if (!o) return;
				y.current.replaceChildren(w);
				let n = Promise.resolve(t(w, S)).then((e) => {
					u = typeof e == "function" ? e : null, o || d();
				}), r = new Promise((t, n) => {
					e = setTimeout(() => n(/* @__PURE__ */ Error("The payment method is not ready in time")), f);
				});
				await Promise.race([n, r]), o && m((e) => e === "loading" ? "ready" : e);
			} catch (e) {
				if (!o) return;
				console.error(`MinPin: the payment method "${i.id}" cannot be shown.`, e), h("failed", O("This way to pay is not available right now. Please try again or choose another way to pay.", "minpin")), o = !1, d();
			} finally {
				clearTimeout(e);
			}
		})(), () => {
			o = !1, window.removeEventListener("pageshow", C), d(), w.remove();
		};
	}, [_]);
	function x() {
		g(null), m("loading"), v(_ + 1);
	}
	if (p === "processing" || p === "closed") return /* @__PURE__ */ W(Mr, { phase: p });
	let S = p === "paying" || p === "waiting";
	return /* @__PURE__ */ W("div", {
		"aria-busy": S,
		children: [
			!c && /* @__PURE__ */ W(Nr, {
				due: n,
				settings: r,
				paying: S
			}),
			h && /* @__PURE__ */ W("div", {
				class: G.error,
				role: "alert",
				children: h
			}),
			p === "loading" && /* @__PURE__ */ W(Pr, { center: !0 }),
			p === "waiting" && /* @__PURE__ */ W("p", {
				role: "status",
				children: O("Checking your payment…", "minpin")
			}),
			/* @__PURE__ */ W("div", {
				ref: y,
				class: G.paymentBox,
				hidden: p === "waiting" || p === "failed"
			}),
			p === "failed" && /* @__PURE__ */ W(q, {
				type: "button",
				variant: "secondary",
				onClick: x,
				children: O("Try again", "minpin")
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/OfflinePayment.jsx
function Xr({ apiClient: e, uid: t, due: n, settings: r, gateway: i, inFull: a = !1, isOnlyWay: o = !1, onDone: s, onPhase: c }) {
	let [l, u] = M(!1), [d, f] = M(null), p = F(!0);
	P(() => () => {
		p.current = !1;
	}, []), P(() => {
		c?.(l ? "paying" : "ready");
	}, [l]), P(() => {
		o && m();
	}, []);
	async function m() {
		if (!l) {
			u(!0), f(null);
			try {
				let r = wr(e), { token: o } = await r.fetchPaymentToken(t, i.id, a), { gateway_payload: c } = await r.createPaymentIntent(o, i.id);
				p.current && s("on-hold", {
					instructions: c?.instructions || "",
					amount: n?.amount_due
				});
			} catch (n) {
				let r = await e.get(`/bookings/public/${t}`).catch(() => null);
				if (!p.current) return;
				if (r?.status === "on-hold") {
					s("on-hold", { instructions: "" });
					return;
				}
				f(nn(n)), u(!1);
			}
		}
	}
	return /* @__PURE__ */ W("div", {
		"aria-busy": l,
		children: [
			i.description && /* @__PURE__ */ W("p", {
				class: G.payText,
				children: i.description
			}),
			/* @__PURE__ */ W("p", {
				class: G.payText,
				children: k(O("To pay: %s. Nothing is charged now.", "minpin"), Gt(n?.amount_due, r))
			}),
			d && /* @__PURE__ */ W("div", {
				class: G.error,
				role: "alert",
				children: d
			}),
			/* @__PURE__ */ W(q, {
				type: "button",
				onClick: m,
				disabled: l,
				children: O(l ? "Processing…" : "Finish booking", "minpin")
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/PayPalPayment.jsx
var Zr = {
	live: "https://www.paypal.com/web-sdk/v6/core",
	test: "https://www.sandbox.paypal.com/web-sdk/v6/core"
}, Qr = [
	"minpin_payment_not_approved",
	"minpin_payment_unavailable",
	"minpin_rate_limited"
], $r = null;
function ei(e) {
	return window.paypal?.createInstance ? Promise.resolve(window.paypal) : ($r ??= new Promise((t, n) => {
		let r = document.createElement("script");
		r.async = !0, r.src = e ? Zr.test : Zr.live;
		let i = () => {
			$r = null, r.remove(), n(/* @__PURE__ */ Error("The PayPal script did not load"));
		};
		r.onload = () => window.paypal?.createInstance ? t(window.paypal) : i(), r.onerror = i, document.head.appendChild(r);
	}), $r);
}
function ti({ apiClient: e, uid: t, due: n, settings: r, gateway: i, onDone: a, onPhase: o, bare: s = !1, inFull: c = !1, pollDelay: l = 2e3, pollTimes: u = 20 }) {
	let [d, f] = M("loading"), [p, m] = M(null), [h, g] = M(null), [_, v] = M(0), y = F(null), b = F(null), { alive: x, waitForServer: S } = jr({
		apiClient: e,
		uid: t,
		onDone: a,
		setPhase: f,
		pollDelay: l,
		pollTimes: u
	});
	P(() => {
		o?.(d);
	}, [d]), P(() => {
		let e = !0;
		return (async () => {
			try {
				let t = await (await ei(i.test_mode)).createInstance({
					clientId: i.client_id,
					components: ["paypal-payments"],
					pageType: "checkout"
				}), a = await t.findEligibleMethods({
					currencyCode: r?.currency,
					amount: n?.amount_due
				});
				if (!e) return;
				if (!a.isEligible("paypal")) throw Error("PayPal is not available for this customer");
				y.current = t.createPayPalOneTimePaymentSession({
					onApprove: ee,
					onCancel: () => C(null, O("You closed the PayPal window. Nothing was charged, and your booking is still waiting for payment.", "minpin")),
					onError: () => C(O("PayPal could not finish the payment. Please try again.", "minpin"))
				}), f("ready");
			} catch {
				if (!e) return;
				m(O("PayPal is not available right now. Please try again.", "minpin")), f("failed");
			}
		})(), () => {
			e = !1;
		};
	}, [_]);
	function C(e, t = null) {
		!x.current || b.current?.approved || (m(e), g(t), f("ready"));
	}
	async function w() {
		let n = wr(e), { token: r } = await n.fetchPaymentToken(t, "paypal", c), { gateway_intent_id: i } = await n.createPaymentIntent(r, "paypal");
		return b.current.id = i, { orderId: i };
	}
	function T() {
		if (d !== "ready") return;
		let e = {
			id: null,
			approved: !1
		};
		b.current = e, m(null), g(null), f("paying");
		let t = null;
		E(w().catch((e) => {
			throw t = nn(e), e;
		})).catch(() => {
			b.current === e && C(t || O("The PayPal window could not be opened. Please try again.", "minpin"));
		});
	}
	async function E(e) {
		await y.current.start({ presentationMode: "auto" }, e);
	}
	async function ee() {
		let n = b.current;
		n.approved = !0, f("waiting");
		try {
			let { status: r } = await wr(e).capturePayment(t, n.id);
			if (!x.current) return;
			if (r === "failed") {
				n.approved = !1, C(O("PayPal could not take the payment, and nothing was charged. Please try again or choose another way to pay.", "minpin"));
				return;
			}
		} catch (e) {
			if (!x.current) return;
			if (Qr.includes(e?.code)) {
				n.approved = !1, C(O("Nothing was charged. Please try again in a minute.", "minpin"));
				return;
			}
		}
		S();
	}
	function te() {
		m(null), f("loading"), v(_ + 1);
	}
	if (d === "processing" || d === "closed") return /* @__PURE__ */ W(Mr, { phase: d });
	let ne = d === "paying" || d === "waiting";
	return /* @__PURE__ */ W("div", {
		"aria-busy": ne,
		children: [
			!s && /* @__PURE__ */ W(Nr, {
				due: n,
				settings: r,
				paying: ne
			}),
			p && /* @__PURE__ */ W("div", {
				class: G.error,
				role: "alert",
				children: p
			}),
			h && /* @__PURE__ */ W("p", {
				class: G.successMeta,
				role: "status",
				children: h
			}),
			d === "loading" && /* @__PURE__ */ W(Pr, { center: !0 }),
			d === "paying" && /* @__PURE__ */ W("p", {
				role: "status",
				children: O("Finish the payment in the PayPal window.", "minpin")
			}),
			d === "waiting" && /* @__PURE__ */ W("p", {
				role: "status",
				children: O("Checking your payment…", "minpin")
			}),
			d === "failed" && /* @__PURE__ */ W(q, {
				type: "button",
				variant: "secondary",
				onClick: te,
				children: O("Try again", "minpin")
			}),
			d === "ready" && /* @__PURE__ */ W("paypal-button", {
				type: "pay",
				class: `paypal-gold ${G.paypalButton}`,
				onClick: T
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/PaymentStep.jsx
var ni = {
	stripe: Vr,
	paypal: ti
};
function ri(e) {
	return Object.hasOwn(ni, e.id) ? ni[e.id] : e.offline ? Xr : e.script_url ? Yr : null;
}
var ii = [
	"paying",
	"waiting",
	"processing",
	"closed"
], ai = ["paying", "waiting"];
function oi(e) {
	return (e?.public_gateways || []).filter(ri);
}
var si = "pay_on_site";
function ci(e) {
	return e?.confirmation_mode === "payment" && oi(e).length > 0;
}
function li({ settings: e, due: t, events: n, ...r }) {
	let i = oi(e), [a, o] = M(i[0].id), [s, c] = M([i[0].id]), [l, u] = M({}), [d, f] = M(!1), [p, m] = M(!(parseFloat(t?.total) > parseFloat(t?.amount_due))), h = F({});
	function g({ id: e, offline: t }, i) {
		let a = ai.includes(h.current[e]);
		h.current[e] = i, t || (ai.includes(i) && n?.paymentStarted(r.uid), (i === "failed" || i === "closed" || i === "ready" && a) && n?.paymentFailed(r.uid)), u((t) => ({
			...t,
			[e]: i
		}));
	}
	let _ = l[a], v = _ === "processing" || _ === "closed", y = ii.includes(_), b = !p && a !== si, x = (e) => d || e === si ? {
		...t,
		amount_due: t?.total ?? t?.amount_due
	} : t;
	function S(e) {
		o(e), c((t) => t.includes(e) ? t : [...t, e]);
	}
	let C = (e, t, n, r, i) => /* @__PURE__ */ W("label", {
		class: G.payOption,
		children: [/* @__PURE__ */ W("input", {
			type: "radio",
			name: e,
			value: t,
			checked: n,
			onChange: r
		}), /* @__PURE__ */ W("span", { children: i })]
	}, t);
	return /* @__PURE__ */ W("div", { children: [
		!v && /* @__PURE__ */ W(Nr, {
			due: b ? {
				...t,
				total: null
			} : x(a),
			settings: e,
			paying: y
		}),
		!v && i.length > 1 && /* @__PURE__ */ W("fieldset", {
			class: G.payChoice,
			disabled: y,
			children: [/* @__PURE__ */ W("legend", { children: O("How would you like to pay?", "minpin") }), i.map(({ id: e, name: t }) => C("minpin-pay-with", e, e === a, () => S(e), t))]
		}),
		b && /* @__PURE__ */ W("fieldset", {
			class: G.payChoice,
			disabled: y,
			children: [
				/* @__PURE__ */ W("legend", { children: O("How much would you like to pay now?", "minpin") }),
				C("minpin-pay-part", "deposit", !d, () => f(!1), k(O("Deposit: %s, the rest at the visit", "minpin"), Gt(t.amount_due, e))),
				C("minpin-pay-part", "full", d, () => f(!0), k(O("The whole price: %s", "minpin"), Gt(t.total, e)))
			]
		}),
		b && !i.find(({ id: e }) => e === a).offline && /* @__PURE__ */ W(q, {
			type: "button",
			onClick: () => m(!0),
			children: O("Continue", "minpin")
		}),
		i.filter(({ id: e, offline: t }) => s.includes(e) && (p || t)).map((t) => {
			let n = ri(t);
			return /* @__PURE__ */ W("div", {
				hidden: t.id !== a,
				children: /* @__PURE__ */ W(n, {
					...r,
					bare: !0,
					settings: e,
					due: x(t.id),
					inFull: d,
					gateway: t,
					isOnlyWay: i.length === 1 && p,
					onPhase: (e) => g(t, e)
				})
			}, t.id);
		})
	] });
}
//#endregion
//#region src/Frontend/AppointmentForm/components/PaymentReturn.jsx
function ui({ apiClient: e, payment: t, settings: n, onDone: r, events: i, pollDelay: a = 2e3, pollTimes: o = 20 }) {
	let { id: s, uid: c, left: l } = t, [u, d] = M("waiting"), [f, p] = M(null), m = (...e) => {
		ur(s), r(...e);
	}, { waitForServer: h } = jr({
		apiClient: e,
		uid: c,
		onDone: m,
		onFailed: p,
		left: l,
		setPhase: d,
		pollDelay: a,
		pollTimes: o
	});
	return P(() => {
		c && h();
	}, []), P(() => {
		(u === "closed" || f) && i?.paymentFailed(c), u === "closed" && ur(s);
	}, [u, f]), c ? f ? /* @__PURE__ */ W(b, { children: [l && !f.payment.failed ? /* @__PURE__ */ W("p", {
		class: G.successMeta,
		role: "status",
		children: O("You have not finished paying. If you have already paid, please don’t pay again: we’ll email you once the booking is confirmed.", "minpin")
	}) : /* @__PURE__ */ W("div", {
		class: G.error,
		role: "alert",
		children: O("The payment did not go through. Please try again.", "minpin")
	}), oi(n).length > 0 && /* @__PURE__ */ W(li, {
		apiClient: e,
		uid: c,
		due: {
			...f.payment,
			total: f.totals?.total
		},
		settings: n,
		onDone: m,
		events: i
	})] }) : u === "processing" || u === "closed" ? /* @__PURE__ */ W(Mr, { phase: u }) : /* @__PURE__ */ W("p", {
		role: "status",
		children: O("Checking your payment…", "minpin")
	}) : /* @__PURE__ */ W("div", {
		role: "status",
		children: [/* @__PURE__ */ W("div", {
			class: G.successTitle,
			children: O("Checking your payment", "minpin")
		}), /* @__PURE__ */ W("p", {
			class: G.successMeta,
			children: O("We cannot show your payment in this browser. We’ll email you once the booking is confirmed. Please don’t pay again.", "minpin")
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/hooks/useFieldId.js
var di = 0;
function fi() {
	let [e] = M(() => (di += 1, `baf-field-${di}`));
	return e;
}
var pi = {
	wrap: "baf-terms-consent-wrap",
	label: "baf-terms-consent-label",
	error: "baf-terms-consent-error",
	srOnly: "baf-terms-consent-srOnly"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/TermsConsent.jsx
function mi({ terms: e, checked: t, error: n, disabled: r, onChange: i, inputRef: a }) {
	let o = fi(), [s, c] = O("I have read and accept %s", "minpin").split("%s");
	return /* @__PURE__ */ W("div", {
		class: pi.wrap,
		children: [/* @__PURE__ */ W("label", {
			class: pi.label,
			children: [/* @__PURE__ */ W("input", {
				ref: a,
				type: "checkbox",
				checked: t,
				disabled: r,
				"aria-required": "true",
				"aria-invalid": n ? "true" : void 0,
				"aria-describedby": n ? o : void 0,
				onChange: (e) => i(e.target.checked)
			}), /* @__PURE__ */ W("span", { children: [
				s,
				/* @__PURE__ */ W("a", {
					href: e.url,
					target: "_blank",
					rel: "noopener",
					children: [e.title || O("the terms and conditions", "minpin"), /* @__PURE__ */ W("span", {
						class: pi.srOnly,
						children: [" ", O("(opens in a new tab)", "minpin")]
					})]
				}),
				c
			] })]
		}), n && /* @__PURE__ */ W("p", {
			id: o,
			class: pi.error,
			children: n
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/BotCheck.jsx
function hi(e, { data: t, locale: n, done: r, expired: i }) {
	let a = window.turnstile.render(e, {
		sitekey: t.site_key,
		language: n || "auto",
		appearance: "interaction-only",
		size: "flexible",
		callback: r,
		"expired-callback": i,
		"error-callback": i
	});
	return {
		reset: () => window.turnstile.reset(a),
		remove: () => window.turnstile.remove(a)
	};
}
var gi = (e) => {
	if (e === "turnstile") return window.turnstile ? hi : null;
	let t = window.minpinBotChecks;
	return t && Object.hasOwn(t, e) && typeof t[e] == "function" ? t[e] : null;
};
function _i({ check: e, control: t, patience: n = 6e4, loading: r = 2e4 }) {
	let i = F(null);
	return P(() => {
		let a = !0, o = null, s = null, c = !1, l = [], u = document.createElement("div"), d = () => Object.assign(Error(O("We could not check that you are a person. Turn off your ad blocker or reload the page and try again.", "minpin")), { forVisitor: !0 }), f = (e = null) => {
			l.forEach(({ timer: t, resolve: n, reject: r }) => {
				clearTimeout(t), e ? r(e) : n(o);
			}), l = [];
		};
		async function p() {
			if (!(s || c)) {
				c = !0;
				try {
					gi(e.id) || await Ur(e.script_url, r);
					let t = gi(e.id);
					if (!t) throw Wr(e.script_url), Error("The script did not register the check");
					if (!a) return;
					i.current.replaceChildren(u), s = t(u, {
						data: e.data || {},
						locale: ve,
						done: (e) => {
							o = e, f();
						},
						expired: () => {
							o = null;
						}
					}) || {};
				} catch (t) {
					console.error(`MinPin: the check "${e.id}" cannot be shown.`, t), f(d());
				} finally {
					c = !1;
				}
			}
		}
		return t.current = {
			token: () => new Promise((e, t) => {
				if (o) {
					e(o);
					return;
				}
				l.push({
					resolve: e,
					reject: t,
					timer: setTimeout(() => f(d()), n)
				}), p();
			}),
			reset() {
				o = null, s?.reset?.();
			}
		}, p(), () => {
			a = !1, t.current = null, f(d()), s?.remove?.(), u.remove();
		};
	}, []), /* @__PURE__ */ W("div", { ref: i });
}
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Icon.jsx
var vi = {
	check: "m5 12.5 4.5 4.5L19 7.5",
	left: "m14.5 5-7 7 7 7",
	right: "m9.5 5 7 7-7 7",
	close: "M6 6l12 12M18 6 6 18",
	people: "M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm-6.5 9c.4-3.6 3-5.5 6.500-5.500s6.100 1.900 6.500 5.500M16 4.300a3.500 3.500 0 0 1 0 6.400M18 14.800c2 .800 3.200 2.600 3.500 5.200"
};
function yi({ name: e, size: t = 18 }) {
	return /* @__PURE__ */ W("svg", {
		width: t,
		height: t,
		viewBox: "0 0 24 24",
		fill: "none",
		stroke: "currentColor",
		"stroke-width": "1.75",
		"stroke-linecap": "round",
		"stroke-linejoin": "round",
		"aria-hidden": "true",
		focusable: "false",
		children: /* @__PURE__ */ W("path", { d: vi[e] })
	});
}
var J = {
	summary: "baf-cart-summary",
	summaryTitle: "baf-cart-summaryTitle",
	items: "baf-cart-items",
	item: "baf-cart-item",
	itemInfo: "baf-cart-itemInfo",
	itemName: "baf-cart-itemName",
	itemMeta: "baf-cart-itemMeta",
	itemEdit: "baf-cart-itemEdit",
	itemPrice: "baf-cart-itemPrice",
	itemRemove: "baf-cart-itemRemove",
	totalRow: "baf-cart-totalRow",
	discount: "baf-cart-discount",
	note: "baf-cart-note",
	add: "baf-cart-add"
}, bi = new Intl.DateTimeFormat(ve, {
	dateStyle: "long",
	timeZone: "UTC"
});
function xi(e, t) {
	return e.serviceId ? !e.date || !e.time ? O("Choose a time", "minpin") : k(O("%1$s at %2$s", "minpin"), bi.format(/* @__PURE__ */ new Date(`${e.date}T00:00:00Z`)), Er(e.time, e.endTime, t)) : O("Choose a service", "minpin");
}
function Si({ item: e, serviceName: t, deposit: n, people: r, who: i, where: a, settings: o, onEdit: s, onRemove: c }) {
	return /* @__PURE__ */ W("li", {
		class: J.item,
		children: [
			/* @__PURE__ */ W("div", {
				class: J.itemInfo,
				children: [
					/* @__PURE__ */ W("div", {
						class: J.itemName,
						children: t
					}),
					/* @__PURE__ */ W("div", {
						class: J.itemMeta,
						children: xi(e, o)
					}),
					i && /* @__PURE__ */ W("div", {
						class: J.itemMeta,
						children: i
					}),
					a && /* @__PURE__ */ W("div", {
						class: J.itemMeta,
						children: a
					}),
					r && /* @__PURE__ */ W("div", {
						class: J.itemMeta,
						children: r
					}),
					n && /* @__PURE__ */ W("div", {
						class: J.itemMeta,
						children: Ut(n, o)
					}),
					s && /* @__PURE__ */ W("button", {
						class: J.itemEdit,
						onClick: s,
						type: "button",
						"aria-label": k(O("Edit “%s”", "minpin"), t),
						children: O("Edit", "minpin")
					})
				]
			}),
			e.serviceId && /* @__PURE__ */ W("div", {
				class: J.itemPrice,
				children: Wt(zt(e), o)
			}),
			c && /* @__PURE__ */ W("button", {
				class: J.itemRemove,
				onClick: c,
				type: "button",
				"aria-label": k(O("Remove “%s”", "minpin"), t),
				children: /* @__PURE__ */ W(yi, {
					name: "close",
					size: 16
				})
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/cart/CartSummary.jsx
function Ci({ title: e = O("Booking Summary", "minpin"), cart: t, services: n, employees: r = [], locations: i = [], coupon: a, settings: o, onRemoveItem: s, onEditItem: c, onAdd: l }) {
	let u = (e) => (n || []).find((t) => t.id === e.serviceId), d = ci(o), f = (e) => e.serviceId ? u(e)?.name || k(O("Service #%d", "minpin"), e.serviceId) : O("New service", "minpin"), { discount: p, total: m, payNow: h } = Bt(Ot(t), a, n || []), g = It(t);
	return /* @__PURE__ */ W("section", {
		class: J.summary,
		"aria-label": e,
		children: [
			/* @__PURE__ */ W("div", {
				class: J.summaryTitle,
				children: e
			}),
			/* @__PURE__ */ W("ul", {
				class: J.items,
				children: t.map((e, n) => /* @__PURE__ */ W(Si, {
					item: e,
					serviceName: f(e),
					people: At(u(e)).max > 1 || e.capacity > 1 ? Nt(u(e), e.capacity) : null,
					who: r.find((t) => t.id === (e.employeeId || e.slotEmployeeId))?.name,
					where: i.find((t) => t.id === (e.locationId || e.slotLocationId))?.name,
					onEdit: c && e.serviceId ? () => c(n) : null,
					deposit: d ? u(e)?.deposit : null,
					settings: o,
					onRemove: t.length > 1 ? () => s(n) : null
				}, n))
			}),
			g && /* @__PURE__ */ W("p", {
				class: J.note,
				children: k(O("“%1$s” and “%2$s” are at the same time with different employees.", "minpin"), f(g[0]), f(g[1]))
			}),
			a && /* @__PURE__ */ W("div", {
				class: J.discount,
				children: [/* @__PURE__ */ W("span", { children: [k(O("Coupon %s", "minpin"), a.code), a.type === "percentage" ? ` (${a.amount}%)` : ""] }), /* @__PURE__ */ W("span", { children: ["−", Gt(p, o)] })]
			}),
			/* @__PURE__ */ W("div", {
				class: J.totalRow,
				"aria-live": "polite",
				children: [/* @__PURE__ */ W("span", { children: O("Total", "minpin") }), /* @__PURE__ */ W("span", { children: Wt(m, o) })]
			}),
			d && /* @__PURE__ */ W(kr, {
				now: h,
				total: m,
				settings: o
			}),
			l && t.every(kt) && (t.length < 10 ? /* @__PURE__ */ W(q, {
				variant: "secondary",
				type: "button",
				className: J.add,
				onClick: l,
				children: O("Add another service", "minpin")
			}) : /* @__PURE__ */ W("p", {
				class: J.note,
				children: k(O("You can book up to %d services at once.", "minpin"), 10)
			}))
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/core/calendar-links.js
var wi = (e) => new Date(e).toISOString().replace(/[-:]|\.\d+/g, "");
function Ti({ title: e, startGmt: t, endGmt: n, location: r = "" }) {
	return `https://calendar.google.com/calendar/render?${new URLSearchParams({
		action: "TEMPLATE",
		text: e,
		dates: `${wi(t)}/${wi(n)}`,
		location: r
	})}`;
}
function Ei({ title: e, startGmt: t, endGmt: n, location: r = "" }) {
	return `https://calendar.yahoo.com/?${new URLSearchParams({
		v: "60",
		title: e,
		st: wi(t),
		et: wi(n),
		in_loc: r
	})}`;
}
var Di = (e) => e.replace(/([\\;,])/g, "\\$1").replace(/\r?\n/g, "\\n");
function Oi(e) {
	let t = (e) => new TextEncoder().encode(e).length, n = "", r = 0;
	for (let i of e) r + t(i) > 75 && (n += "\r\n ", r = 1), n += i, r += t(i);
	return n;
}
function ki(e, t, n = window.location.hostname) {
	return `${[
		"BEGIN:VCALENDAR",
		"VERSION:2.0",
		"PRODID:-//Appointments//Booking form//EN",
		...e.flatMap(({ title: e, startGmt: r, endGmt: i, location: a = "" }, o) => [
			"BEGIN:VEVENT",
			`DTSTAMP:${wi((/* @__PURE__ */ new Date()).toISOString())}`,
			`UID:${t}-${o + 1}@${n}`,
			`DTSTART:${wi(r)}`,
			`DTEND:${wi(i)}`,
			`SUMMARY:${Di(e)}`,
			`LOCATION:${Di(a)}`,
			"END:VEVENT"
		]),
		"END:VCALENDAR"
	].map(Oi).join("\r\n")}\r\n`;
}
var Y = {
	visits: "baf-booking-done-visits",
	visit: "baf-booking-done-visit",
	total: "baf-booking-done-total",
	detail: "baf-booking-done-detail",
	calendar: "baf-booking-done-calendar",
	calendarTitle: "baf-booking-done-calendarTitle",
	links: "baf-booking-done-links",
	linksName: "baf-booking-done-linksName",
	link: "baf-booking-done-link",
	again: "baf-booking-done-again"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/BookingDone.jsx
function Ai({ visits: e, uid: t }) {
	let [n, r] = M("");
	return P(() => {
		let n = URL.createObjectURL(new Blob([ki(e, t)], { type: "text/calendar" }));
		return r(n), () => URL.revokeObjectURL(n);
	}, [t, e.length]), /* @__PURE__ */ W("section", {
		class: Y.calendar,
		children: [
			/* @__PURE__ */ W("h3", {
				class: Y.calendarTitle,
				children: O("Add to calendar", "minpin")
			}),
			e.map((t, r) => /* @__PURE__ */ W("div", {
				class: Y.links,
				children: [
					e.length > 1 && /* @__PURE__ */ W("span", {
						class: Y.linksName,
						children: t.title
					}),
					/* @__PURE__ */ W("a", {
						class: Y.link,
						href: Ti(t),
						target: "_blank",
						rel: "noopener noreferrer",
						children: "Google"
					}),
					/* @__PURE__ */ W("a", {
						class: Y.link,
						href: Ei(t),
						target: "_blank",
						rel: "noopener noreferrer",
						children: "Yahoo"
					}),
					e.length === 1 && /* @__PURE__ */ W("a", {
						class: Y.link,
						href: n,
						download: "booking.ics",
						children: "Apple, Outlook"
					})
				]
			}, r)),
			e.length > 1 && /* @__PURE__ */ W("div", {
				class: Y.links,
				children: /* @__PURE__ */ W("a", {
					class: Y.link,
					href: n,
					download: "booking.ics",
					children: "Apple, Outlook"
				})
			})
		]
	});
}
function ji({ booking: e, visits: t, email: n, asksAccount: r = !1, settings: i, onAgain: a }) {
	let o = F(null);
	P(() => {
		o.current?.focus();
	}, []);
	let s = e?.status === "pending" || e?.status === "on-hold", c = e?.totals?.total, l = e?.sends_email !== !1, u = s ? O(l ? "Your booking is awaiting confirmation. We’ll email you once it’s approved." : "Your booking is awaiting confirmation.", "minpin") : l && k(O("A confirmation has been sent to %s", "minpin"), n || O("your email", "minpin"));
	return /* @__PURE__ */ W(b, { children: [
		/* @__PURE__ */ W("div", {
			ref: o,
			tabIndex: -1,
			class: G.success,
			children: [
				/* @__PURE__ */ W("span", {
					class: G.successIcon,
					children: /* @__PURE__ */ W(yi, {
						name: "check",
						size: 26
					})
				}),
				/* @__PURE__ */ W("div", {
					class: G.successTitle,
					children: O(s ? "Booking Received!" : "Booking Confirmed!", "minpin")
				}),
				u && /* @__PURE__ */ W("p", {
					class: G.successMeta,
					children: u
				}),
				r && /* @__PURE__ */ W("p", {
					class: G.successMeta,
					children: O("If a new account can be created for this address, we’ll email you a link to choose a password. If you already have one, just sign in.", "minpin")
				})
			]
		}),
		t.length > 0 && /* @__PURE__ */ W("ul", {
			class: Y.visits,
			children: [t.map((e, t) => /* @__PURE__ */ W("li", {
				class: Y.visit,
				children: [
					/* @__PURE__ */ W("strong", { children: e.title }),
					/* @__PURE__ */ W("span", { children: xi(e, i) }),
					e.details.map((e) => /* @__PURE__ */ W("span", {
						class: Y.detail,
						children: e
					}, e))
				]
			}, t)), c !== void 0 && /* @__PURE__ */ W("li", {
				class: Y.total,
				children: [/* @__PURE__ */ W("span", { children: O("Total", "minpin") }), /* @__PURE__ */ W("span", { children: Wt(c, i) })]
			})]
		}),
		e?.paysLater?.instructions && /* @__PURE__ */ W("section", {
			class: G.payHow,
			children: [
				/* @__PURE__ */ W("h3", { children: O("How to pay", "minpin") }),
				/* @__PURE__ */ W("p", { children: k(O("To pay: %s", "minpin"), Gt(e.paysLater.amount, i)) }),
				/* @__PURE__ */ W("p", { children: e.paysLater.instructions })
			]
		}),
		t.length > 0 && t.every((e) => e.startGmt) && /* @__PURE__ */ W(Ai, {
			visits: t,
			uid: e.uid
		}),
		/* @__PURE__ */ W(q, {
			variant: "secondary",
			type: "button",
			className: Y.again,
			onClick: a,
			children: O("Book again", "minpin")
		})
	] });
}
var Mi = {
	bar: "baf-linked-choice-bar",
	names: "baf-linked-choice-names"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/LinkedChoice.jsx
function Ni({ names: e, onShowAll: t }) {
	return /* @__PURE__ */ W("div", {
		class: Mi.bar,
		children: [e.length > 0 && /* @__PURE__ */ W("strong", {
			class: Mi.names,
			children: e.join(", ")
		}), /* @__PURE__ */ W(q, {
			variant: "secondary",
			type: "button",
			onClick: t,
			children: O("Show all services", "minpin")
		})]
	});
}
var Pi = {
	progress: "baf-progress-bar-progress",
	steps: "baf-progress-bar-steps",
	step: "baf-progress-bar-step",
	reached: "baf-progress-bar-reached",
	name: "baf-progress-bar-name",
	count: "baf-progress-bar-count",
	now: "baf-progress-bar-now"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/ProgressBar.jsx
function Fi({ steps: e, currentStep: t, onStep: n }) {
	return e.length < 2 ? null : /* @__PURE__ */ W("nav", {
		class: Pi.progress,
		"aria-label": O("Form progress", "minpin"),
		children: [
			/* @__PURE__ */ W("span", {
				class: Pi.now,
				"data-title": e[t]?.title,
				"aria-hidden": "true"
			}),
			/* @__PURE__ */ W("ol", {
				class: Pi.steps,
				children: e.map((e, r) => /* @__PURE__ */ W("li", {
					class: `${Pi.step} ${r <= t ? Pi.reached : ""}`,
					"aria-current": r === t ? "step" : void 0,
					children: r < t && n ? /* @__PURE__ */ W("button", {
						type: "button",
						class: Pi.name,
						onClick: () => n(r),
						children: [/* @__PURE__ */ W(yi, {
							name: "check",
							size: 14
						}), e.title]
					}) : /* @__PURE__ */ W("span", {
						class: Pi.name,
						children: e.title
					})
				}, e.id))
			}),
			/* @__PURE__ */ W("span", {
				class: Pi.count,
				children: k(O("%1$d of %2$d", "minpin"), t + 1, e.length)
			})
		]
	});
}
var X = {
	sheet: "baf-wizard-sheet",
	stepContent: "baf-wizard-stepContent",
	nav: "baf-wizard-nav",
	next: "baf-wizard-next",
	note: "baf-wizard-note",
	hint: "baf-wizard-hint",
	noteTitle: "baf-wizard-noteTitle",
	noteWhen: "baf-wizard-noteWhen",
	sides: "baf-wizard-sides",
	aside: "baf-wizard-aside",
	lineBody: "baf-wizard-lineBody",
	lines: "baf-wizard-lines",
	line: "baf-wizard-line",
	lineHead: "baf-wizard-lineHead",
	lineMark: "baf-wizard-lineMark",
	lineOpen: "baf-wizard-lineOpen",
	lineDone: "baf-wizard-lineDone",
	lineText: "baf-wizard-lineText",
	lineTitle: "baf-wizard-lineTitle",
	lineValue: "baf-wizard-lineValue",
	lineEdit: "baf-wizard-lineEdit"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/StepNavigation.jsx
function Ii({ currentStep: e, totalSteps: t, onPrev: n, onNext: r, canProceed: i = !0, missing: a = "", hint: o = "", isSubmitting: s = !1, note: c, withBack: l = !0 }) {
	let u = e === t - 1;
	return /* @__PURE__ */ W("div", {
		class: X.nav,
		children: [
			l && e > 0 && /* @__PURE__ */ W(q, {
				variant: "secondary",
				type: "button",
				onClick: n,
				disabled: s,
				children: O("Back", "minpin")
			}),
			o && /* @__PURE__ */ W("div", {
				class: `${X.note} ${X.hint}`,
				role: "alert",
				children: o
			}),
			!o && c && /* @__PURE__ */ W("div", {
				class: X.note,
				children: [/* @__PURE__ */ W("span", {
					class: X.noteTitle,
					children: c.title
				}), c.when && /* @__PURE__ */ W("span", {
					class: X.noteWhen,
					children: c.when
				})]
			}),
			/* @__PURE__ */ W(q, {
				type: "button",
				className: X.next,
				onClick: r,
				disabled: !i || s,
				"data-missing": a || void 0,
				children: O(s ? "Submitting..." : u ? "Book now" : "Next", "minpin")
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/WizardShell.jsx
function Li({ steps: e, currentStep: t, onPrev: n, onNext: r, onStep: i, canProceed: a, missing: o, hint: s, isSubmitting: c, contentRef: l, top: u, note: d, aside: f, valueOf: p, layout: m = "steps", children: h }) {
	let g = /* @__PURE__ */ W("div", {
		ref: l,
		class: X.stepContent,
		tabIndex: -1,
		children: h
	}), _ = (i) => /* @__PURE__ */ W(Ii, {
		currentStep: t,
		totalSteps: e.length,
		onPrev: n,
		onNext: r,
		canProceed: a,
		missing: o,
		hint: s,
		isSubmitting: c,
		...i
	});
	return m === "accordion" ? /* @__PURE__ */ W("div", {
		class: X.sheet,
		children: [u, /* @__PURE__ */ W("ol", {
			class: X.lines,
			children: e.map((e, n) => {
				let r = n < t, a = r ? p?.(e) : null;
				return /* @__PURE__ */ W("li", {
					class: `${X.line} ${n === t ? X.lineOpen : ""}`,
					"aria-current": n === t ? "step" : void 0,
					children: [/* @__PURE__ */ W("div", {
						class: X.lineHead,
						children: [
							/* @__PURE__ */ W("span", {
								class: `${X.lineMark} ${r ? X.lineDone : ""}`,
								"aria-hidden": "true",
								children: r ? /* @__PURE__ */ W(yi, {
									name: "check",
									size: 14
								}) : n + 1
							}),
							/* @__PURE__ */ W("span", {
								class: X.lineText,
								children: [/* @__PURE__ */ W("span", {
									class: X.lineTitle,
									children: e.title
								}), a && /* @__PURE__ */ W("span", {
									class: X.lineValue,
									children: a
								})]
							}),
							r && /* @__PURE__ */ W("button", {
								type: "button",
								class: X.lineEdit,
								disabled: c,
								onClick: () => i(n),
								"aria-label": k(O("Change “%s”", "minpin"), e.title),
								children: O("Change", "minpin")
							})
						]
					}), n === t && /* @__PURE__ */ W("div", {
						class: X.lineBody,
						children: [g, _({ withBack: !1 })]
					})]
				}, e.id);
			})
		})]
	}) : /* @__PURE__ */ W(b, { children: [/* @__PURE__ */ W("div", {
		class: X.sheet,
		children: [
			u,
			/* @__PURE__ */ W(Fi, {
				steps: e,
				currentStep: t,
				onStep: c ? void 0 : i
			}),
			f ? /* @__PURE__ */ W("div", {
				class: X.sides,
				children: [g, /* @__PURE__ */ W("div", {
					class: X.aside,
					children: f
				})]
			}) : g
		]
	}), _({ note: f ? void 0 : d })] });
}
var Ri = {
	choices: "baf-choices-choices",
	legend: "baf-choices-legend",
	cards: "baf-choices-cards",
	chips: "baf-choices-chips",
	card: "baf-choices-card",
	chip: "baf-choices-chip",
	radio: "baf-choices-radio",
	photo: "baf-choices-photo",
	text: "baf-choices-text",
	name: "baf-choices-name",
	note: "baf-choices-note"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Choices.jsx
function zi({ label: e, options: t, value: n, onChange: r, chips: i = !1, disabled: a = !1 }) {
	let o = fi();
	return /* @__PURE__ */ W("fieldset", {
		class: Ri.choices,
		disabled: a,
		children: [/* @__PURE__ */ W("legend", {
			class: Ri.legend,
			children: e
		}), /* @__PURE__ */ W("div", {
			class: i ? Ri.chips : Ri.cards,
			children: t.map((e) => /* @__PURE__ */ W("label", {
				class: i ? Ri.chip : Ri.card,
				children: [
					/* @__PURE__ */ W("input", {
						class: Ri.radio,
						type: "radio",
						name: o,
						value: e.value,
						checked: e.value === n,
						onChange: () => r(e.value)
					}),
					e.image && /* @__PURE__ */ W("img", {
						class: Ri.photo,
						src: e.image,
						alt: "",
						loading: "lazy"
					}),
					!e.image && e.icon && /* @__PURE__ */ W("span", {
						class: Ri.photo,
						children: /* @__PURE__ */ W(yi, { name: e.icon })
					}),
					/* @__PURE__ */ W("span", {
						class: Ri.text,
						children: [/* @__PURE__ */ W("span", {
							class: Ri.name,
							children: e.label
						}), e.note && /* @__PURE__ */ W("span", {
							class: Ri.note,
							children: e.note
						})]
					})
				]
			}, e.value))
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Select.jsx
function Bi({ label: e, error: t, options: n = [], placeholder: r, id: i, value: a, ...o }) {
	let s = fi(), c = i || s, l = n.some((e) => e.value === a) ? a : "";
	return /* @__PURE__ */ W("div", {
		class: K.fieldGroup,
		children: [
			e && /* @__PURE__ */ W("label", {
				class: K.label,
				for: c,
				children: e
			}),
			/* @__PURE__ */ W("select", {
				id: c,
				value: l,
				class: `${K.input} ${t ? K.inputError : ""}`,
				...o,
				children: [r && /* @__PURE__ */ W("option", {
					value: "",
					children: r
				}), n.map((e) => /* @__PURE__ */ W("option", {
					value: e.value,
					children: e.label
				}, e.value))]
			}),
			t && /* @__PURE__ */ W("p", {
				class: K.errorText,
				children: t
			})
		]
	});
}
var Z = {
	group: "baf-field-groups-group",
	groupTitle: "baf-field-groups-groupTitle",
	groupDisabled: "baf-field-groups-groupDisabled",
	note: "baf-field-groups-note",
	about: "baf-field-groups-about",
	customer: "baf-field-groups-customer",
	coupon: "baf-field-groups-coupon",
	couponCode: "baf-field-groups-couponCode",
	couponOff: "baf-field-groups-couponOff",
	couponEntry: "baf-field-groups-couponEntry",
	times: "baf-field-groups-times",
	when: "baf-field-groups-when"
}, Vi = {
	list: "baf-services-list",
	search: "baf-services-search",
	nothing: "baf-services-nothing",
	tiles: "baf-services-tiles",
	service: "baf-services-service",
	image: "baf-services-image",
	info: "baf-services-info",
	name: "baf-services-name",
	facts: "baf-services-facts",
	about: "baf-services-about",
	price: "baf-services-price",
	per: "baf-services-per",
	mark: "baf-services-mark"
}, Hi = {
	list: 5,
	tiles: 6
}, Ui = 3, Wi = 10, Gi = (e) => (e || "").toLocaleLowerCase();
function Ki(e) {
	return e[0] > 0 ? e.length > 1 ? k(O("%1$d–%2$d min", "minpin"), e[0], e[1]) : k(O("%d min", "minpin"), e[0]) : null;
}
function qi({ service: e, employees: t, settings: n, selected: r, onSelect: i }) {
	let { prices: a, minutes: o } = Dt(e, t), s = Wt(a[0], n), c = At(e);
	return /* @__PURE__ */ W("button", {
		type: "button",
		class: Vi.service,
		"aria-pressed": r,
		onClick: () => i(e.id),
		children: [
			e.image_url && /* @__PURE__ */ W("img", {
				class: Vi.image,
				src: e.image_url,
				alt: "",
				loading: "lazy"
			}),
			/* @__PURE__ */ W("span", {
				class: Vi.info,
				children: [
					/* @__PURE__ */ W("span", {
						class: Vi.name,
						children: e.name
					}),
					/* @__PURE__ */ W("span", {
						class: Vi.facts,
						children: [
							Ki(o) && /* @__PURE__ */ W("span", { children: Ki(o) }),
							c.max > 1 && /* @__PURE__ */ W("span", { children: Nt(e, c.min === c.max ? c.max : `${c.min}–${c.max}`) }),
							e.deposit && ci(n) && /* @__PURE__ */ W("span", { children: Ut(e.deposit, n) })
						]
					}),
					e.description && /* @__PURE__ */ W("span", {
						class: Vi.about,
						children: e.description
					})
				]
			}),
			/* @__PURE__ */ W("span", {
				class: Vi.price,
				children: [/* @__PURE__ */ W("span", { children: a.length > 1 ? k(O("From %s", "minpin"), s) : s }), c.max > 1 && e.multiply_price && a[a.length - 1] > 0 && /* @__PURE__ */ W("span", {
					class: Vi.per,
					children: O("per person", "minpin")
				})]
			}),
			/* @__PURE__ */ W("span", {
				class: Vi.mark,
				children: /* @__PURE__ */ W(yi, {
					name: "check",
					size: 14
				})
			})
		]
	});
}
function Ji({ services: e, employees: t = [], selectedId: n, onSelect: r, settings: i, disabled: a, labels: o = {}, category: s, view: c = {}, unfolded: l = !1 }) {
	let [u, d] = M(!1), [f, p] = M(!1), [m, h] = M(""), g = e.find((e) => e.id === n), _ = !!g && !f && !l && e.length > Ui, v = Gi(m).split(/\s+/).filter(Boolean), y = v.length === 0 ? e : e.filter((e) => v.every((t) => Gi(`${e.name} ${e.description || ""}`).includes(t))), b = Hi[c.service_view] || Hi.list, x = !u && y.length > b + 1 && y.findIndex((e) => e.id === n) < b, S = _ ? [g] : y.slice(0, x ? b : void 0), C = (e) => {
		p(!1), h(""), r(e);
	}, w = s && {
		label: o.category || O("Category", "minpin"),
		options: s.options.map(({ id: e, name: t }) => ({
			value: String(e),
			label: t
		})),
		value: s.value ? String(s.value) : ""
	}, T = (e) => {
		d(!1), s.onChange(e ? Number(e) : null);
	}, E = O("All services", "minpin");
	return /* @__PURE__ */ W("div", {
		class: `${Z.group} ${a ? Z.groupDisabled : ""}`,
		children: [
			/* @__PURE__ */ W("h3", {
				class: Z.groupTitle,
				"data-own": o.service ? "" : void 0,
				children: o.service || O("Choose a Service", "minpin")
			}),
			!_ && w && (c.choices === "dropdown" ? /* @__PURE__ */ W(Bi, {
				...w,
				placeholder: E,
				onChange: (e) => T(e.target.value)
			}) : /* @__PURE__ */ W(zi, {
				...w,
				chips: !0,
				options: [{
					value: "",
					label: E
				}, ...w.options],
				onChange: T
			})),
			!_ && e.length > Wi && /* @__PURE__ */ W("input", {
				type: "search",
				class: `${K.input} ${Vi.search}`,
				value: m,
				onInput: (e) => h(e.target.value),
				placeholder: O("Find a service", "minpin"),
				"aria-label": O("Find a service", "minpin")
			}),
			/* @__PURE__ */ W("div", {
				class: c.service_view === "tiles" && !_ ? Vi.tiles : Vi.list,
				children: S.map((e) => /* @__PURE__ */ W(qi, {
					service: e,
					employees: t,
					settings: i,
					selected: e.id === n,
					onSelect: C
				}, e.id))
			}),
			y.length === 0 && /* @__PURE__ */ W("p", {
				class: Vi.nothing,
				role: "status",
				children: O("No services found.", "minpin")
			}),
			_ && /* @__PURE__ */ W("button", {
				type: "button",
				class: K.link,
				onClick: () => p(!0),
				children: O("Choose another service", "minpin")
			}),
			!_ && x && /* @__PURE__ */ W("button", {
				type: "button",
				class: K.link,
				onClick: () => d(!0),
				children: k(O("Show all %d services", "minpin"), y.length)
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/EmployeeSelection.jsx
function Yi(e, t, n) {
	let r = Tt(t, e.id);
	return r ? [r.duration_minutes && k(O("%d min", "minpin"), r.duration_minutes), r.price && n && Wt(Et(t, e.id), n)].filter(Boolean).join(", ") : "";
}
function Xi({ employees: e, service: t, settings: n, selectedId: r, onSelect: i, disabled: a, label: o, dropdown: s = !1 }) {
	let c = e.find((e) => e.id === r)?.bio, l = {
		label: o || O("Employee", "minpin"),
		disabled: a,
		value: r ? String(r) : ""
	}, u = {
		value: "",
		label: O("Any available", "minpin")
	}, d = (e) => i(e ? Number(e) : null);
	return /* @__PURE__ */ W("div", {
		class: `${Z.group} ${a ? Z.groupDisabled : ""}`,
		children: [s ? /* @__PURE__ */ W(Bi, {
			...l,
			options: [u, ...e.map((e) => {
				let r = Yi(e, t, n);
				return {
					value: String(e.id),
					label: r ? `${e.name} (${r})` : e.name
				};
			})],
			onChange: (e) => d(e.target.value)
		}) : /* @__PURE__ */ W(zi, {
			...l,
			options: [{
				...u,
				icon: "people"
			}, ...e.map((e) => ({
				value: String(e.id),
				label: e.name,
				note: Yi(e, t, n),
				image: e.avatar_url || void 0
			}))],
			onChange: d
		}), c && /* @__PURE__ */ W("p", {
			class: Z.about,
			children: c
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/LocationSelection.jsx
function Zi({ locations: e, selectedId: t, onSelect: n, disabled: r, label: i, dropdown: a = !1 }) {
	let o = e.find((e) => e.id === t)?.description, s = {
		label: i || O("Location", "minpin"),
		disabled: r,
		value: t ? String(t) : ""
	}, c = (e) => n(e ? Number(e) : null);
	return /* @__PURE__ */ W("div", {
		class: `${Z.group} ${r ? Z.groupDisabled : ""}`,
		children: [a ? /* @__PURE__ */ W(Bi, {
			...s,
			placeholder: O("Any location", "minpin"),
			options: e.map((e) => ({
				value: String(e.id),
				label: e.name + (e.address ? `, ${e.address}` : "")
			})),
			onChange: (e) => c(e.target.value)
		}) : /* @__PURE__ */ W(zi, {
			...s,
			options: [{
				value: "",
				label: O("Any location", "minpin")
			}, ...e.map((e) => ({
				value: String(e.id),
				label: e.name,
				note: e.address
			}))],
			onChange: c
		}), o && /* @__PURE__ */ W("p", {
			class: Z.about,
			children: o
		})]
	});
}
var Q = {
	calendar: "baf-calendar-calendar",
	week: "baf-calendar-week",
	header: "baf-calendar-header",
	monthTitle: "baf-calendar-monthTitle",
	navs: "baf-calendar-navs",
	navBtn: "baf-calendar-navBtn",
	day: "baf-calendar-day",
	stripDay: "baf-calendar-stripDay",
	grid: "baf-calendar-grid",
	dayName: "baf-calendar-dayName",
	dayEmpty: "baf-calendar-dayEmpty",
	dayDisabled: "baf-calendar-dayDisabled",
	dayAvailable: "baf-calendar-dayAvailable",
	daySelected: "baf-calendar-daySelected",
	dayToday: "baf-calendar-dayToday",
	strip: "baf-calendar-strip",
	stripName: "baf-calendar-stripName",
	stripNumber: "baf-calendar-stripNumber"
}, Qi = (e) => new Intl.DateTimeFormat(ve, {
	...e,
	timeZone: "UTC"
}), $i = Qi({ weekday: "short" }), ea = Qi({ month: "long" }), ta = Array.from({ length: 7 }, (e, t) => $i.format(Date.UTC(2024, 0, 7 + t))), na = Array.from({ length: 12 }, (e, t) => {
	let n = ea.format(Date.UTC(2024, t, 1));
	return n.charAt(0).toLocaleUpperCase(ve) + n.slice(1);
});
function ra(e, t, n, r) {
	let i = new Date(e, t, 1), a = new Date(e, t + 1, 0), o = (i.getDay() - n + 7) % 7, s = [], c = r.startsWith(ia(e, t, 1).slice(0, 7)) ? Math.max(0, Math.floor((o + Number(r.slice(8)) - 1) / 7) * 7 - o) : 0;
	if (c === 0) for (let e = 0; e < o; e++) s.push(null);
	for (let e = c + 1; e <= a.getDate(); e++) s.push(e);
	return s;
}
function ia(e, t, n) {
	return `${e}-${String(t + 1).padStart(2, "0")}-${String(n).padStart(2, "0")}`;
}
function aa({ today: e, selectedDate: t, onDateSelect: n, availableDates: r = [], onMonthChange: i, focusDate: a, weekStart: o = 1 }) {
	let [s, c] = (t || e).split("-").map(Number), [l, u] = M(s), [d, f] = M(c - 1);
	P(() => {
		if (!a) return;
		let [e, t] = a.split("-").map(Number);
		u(e), f(t - 1);
	}, [a]);
	let p = I(() => ra(l, d, o, e), [
		l,
		d,
		o,
		e
	]), m = I(() => new Set(r), [r]);
	function h(e) {
		let t = d + e, n = l;
		t > 11 && (t = 0, n++), t < 0 && (t = 11, n--), f(t), u(n), i?.(n, t);
	}
	return /* @__PURE__ */ W("div", {
		class: Q.calendar,
		children: [/* @__PURE__ */ W("div", {
			class: Q.header,
			children: [/* @__PURE__ */ W("span", {
				class: Q.monthTitle,
				children: [
					na[d],
					" ",
					l
				]
			}), /* @__PURE__ */ W("span", {
				class: Q.navs,
				children: [/* @__PURE__ */ W("button", {
					class: Q.navBtn,
					onClick: () => h(-1),
					type: "button",
					"aria-label": O("Previous month", "minpin"),
					children: /* @__PURE__ */ W(yi, { name: "left" })
				}), /* @__PURE__ */ W("button", {
					class: Q.navBtn,
					onClick: () => h(1),
					type: "button",
					"aria-label": O("Next month", "minpin"),
					children: /* @__PURE__ */ W(yi, { name: "right" })
				})]
			})]
		}), /* @__PURE__ */ W("div", {
			class: Q.grid,
			children: [ta.map((e, t) => ta[(t + o) % 7]).map((e) => /* @__PURE__ */ W("div", {
				class: Q.dayName,
				children: e
			}, e)), p.map((r, i) => {
				if (r === null) return /* @__PURE__ */ W("div", { class: Q.dayEmpty }, `e${i}`);
				let a = ia(l, d, r), o = a === e, s = a === t, c = m.has(a), u = c && a >= e;
				return /* @__PURE__ */ W("button", {
					type: "button",
					class: [
						Q.day,
						!u && !s ? Q.dayDisabled : "",
						c ? Q.dayAvailable : "",
						s ? Q.daySelected : "",
						o && !s ? Q.dayToday : ""
					].filter(Boolean).join(" "),
					disabled: !u && !s,
					"aria-pressed": s,
					onClick: () => u && n(a),
					children: r
				}, a);
			})]
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/WeekStrip.jsx
var oa = 864e5, sa = (e) => new Intl.DateTimeFormat(ve, {
	...e,
	timeZone: "UTC"
}), ca = sa({ weekday: "short" }), la = sa({
	month: "long",
	year: "numeric"
}), ua = sa({ dateStyle: "full" }), da = (e) => Date.parse(`${e}T00:00:00Z`), fa = (e) => new Date(e).toISOString().slice(0, 10);
function pa(e, t) {
	let n = da(e);
	return n - (new Date(n).getUTCDay() - t + 7) % 7 * oa;
}
function ma({ today: e, selectedDate: t, onDateSelect: n, availableDates: r = [], onMonthChange: i, focusDate: a, weekStart: o = 1 }) {
	let [s, c] = M(() => pa(t || e, o));
	P(() => {
		let e = t || a;
		e && c(pa(e, o));
	}, [t, a]);
	let l = I(() => new Set(r), [r]), u = Array.from({ length: 7 }, (e, t) => s + t * oa);
	function d(e) {
		let t = s + e * 7 * oa;
		c(t);
		let n = new Date(t + 3 * oa), r = new Date(s + 3 * oa), a = new Date(t + 6 * oa), o = e > 0 ? a : n;
		o.getUTCMonth() !== r.getUTCMonth() && i?.(o.getUTCFullYear(), o.getUTCMonth());
	}
	return /* @__PURE__ */ W("div", {
		class: Q.week,
		children: [/* @__PURE__ */ W("div", {
			class: Q.header,
			children: [/* @__PURE__ */ W("span", {
				class: Q.monthTitle,
				children: la.format(u[3])
			}), /* @__PURE__ */ W("span", {
				class: Q.navs,
				children: [/* @__PURE__ */ W("button", {
					class: Q.navBtn,
					type: "button",
					disabled: u[0] <= da(e),
					onClick: () => d(-1),
					"aria-label": O("Previous week", "minpin"),
					children: /* @__PURE__ */ W(yi, { name: "left" })
				}), /* @__PURE__ */ W("button", {
					class: Q.navBtn,
					type: "button",
					onClick: () => d(1),
					"aria-label": O("Next week", "minpin"),
					children: /* @__PURE__ */ W(yi, { name: "right" })
				})]
			})]
		}), /* @__PURE__ */ W("div", {
			class: Q.strip,
			children: u.map((r) => {
				let i = fa(r), a = i === t, o = l.has(i) && i >= e;
				return /* @__PURE__ */ W("button", {
					type: "button",
					disabled: !o && !a,
					"aria-pressed": a,
					"aria-label": ua.format(r),
					class: [
						Q.stripDay,
						o ? Q.dayAvailable : "",
						a ? Q.daySelected : ""
					].filter(Boolean).join(" "),
					onClick: () => o && n(i),
					children: [/* @__PURE__ */ W("span", {
						class: Q.stripName,
						children: ca.format(r)
					}), /* @__PURE__ */ W("span", {
						class: Q.stripNumber,
						children: new Date(r).getUTCDate()
					})]
				}, i);
			})
		})]
	});
}
var ha = {
	part: "baf-time-slots-part",
	partName: "baf-time-slots-partName",
	grid: "baf-time-slots-grid",
	ranges: "baf-time-slots-ranges",
	slot: "baf-time-slots-slot",
	slotSelected: "baf-time-slots-slotSelected",
	empty: "baf-time-slots-empty"
}, ga = 8;
function _a(e) {
	return [
		[O("Morning", "minpin"), (e) => e < 12],
		[O("Afternoon", "minpin"), (e) => e >= 12 && e < 17],
		[O("Evening", "minpin"), (e) => e >= 17]
	].map(([t, n]) => [t, e.filter((e) => n(Number(e.time.slice(0, 2))))]).filter(([, e]) => e.length > 0);
}
function va({ slots: e, selectedTime: t, onTimeSelect: n, labelOf: r = (e) => e.time, isRange: i = !1, plain: a = !1 }) {
	if (!e || e.length === 0) return /* @__PURE__ */ W("div", {
		class: ha.empty,
		children: O("No available time slots for this date", "minpin")
	});
	let o = e.length > ga && !a ? _a(e) : [], s = (e) => /* @__PURE__ */ W("div", {
		class: `${ha.grid} ${i ? ha.ranges : ""}`,
		children: e.map((e) => /* @__PURE__ */ W("button", {
			type: "button",
			"aria-pressed": e.time === t,
			class: `${ha.slot} ${e.time === t ? ha.slotSelected : ""}`,
			onClick: () => n(e),
			children: r(e)
		}, e.time))
	});
	return o.length > 1 ? o.map(([e, t]) => /* @__PURE__ */ W("div", {
		class: ha.part,
		children: [/* @__PURE__ */ W("div", {
			class: ha.partName,
			children: e
		}), s(t)]
	}, e)) : s(e);
}
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Stepper.jsx
function ya({ label: e, value: t, min: n, max: r, onChange: i }) {
	let a = fi(), o = (e, a, o) => {
		let s = t + e, c = s < n || s > r;
		return /* @__PURE__ */ W("button", {
			type: "button",
			class: K.stepperButton,
			"aria-label": a,
			"aria-disabled": c,
			onClick: () => !c && i(s),
			children: o
		});
	};
	return /* @__PURE__ */ W("div", {
		class: K.stepper,
		role: "group",
		"aria-labelledby": a,
		children: [
			/* @__PURE__ */ W("span", {
				id: a,
				class: K.stepperLabel,
				children: e
			}),
			o(-1, O("Fewer", "minpin"), "−"),
			/* @__PURE__ */ W("output", {
				class: K.stepperValue,
				"aria-live": "polite",
				children: t
			}),
			o(1, O("More", "minpin"), "+")
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/DateTime.jsx
function ba({ today: e, getDatesWithSlots: t, getSlotsForDate: n, selectedDate: r, selectedTime: i, onDateSelect: a, onTimeSelect: o, onMonthChange: s, openedMonth: c, loading: l, disabled: u, settings: d = {}, title: f, endOf: p, people: m, onPeople: h, calendar: g = "month" }) {
	let _ = [...t()].sort(), v = c ? _.find((e) => e.startsWith(c)) : _[0], y = g === "week" ? ma : aa, b = r ? n(r) : [];
	return P(() => {
		!l && !r && v && a(v);
	}, [
		r,
		v,
		l
	]), /* @__PURE__ */ W("div", {
		class: `${Z.group} ${u ? Z.groupDisabled : ""}`,
		children: [
			/* @__PURE__ */ W("h3", {
				class: Z.groupTitle,
				"data-own": f ? "" : void 0,
				children: f || O("Pick Date & Time", "minpin")
			}),
			m && /* @__PURE__ */ W(ya, {
				...m,
				onChange: h
			}),
			/* @__PURE__ */ W("div", {
				class: g === "week" ? void 0 : Z.when,
				children: [/* @__PURE__ */ W(y, {
					today: e,
					weekStart: d.week_start,
					selectedDate: r,
					onDateSelect: a,
					availableDates: _,
					onMonthChange: s,
					focusDate: !r && !c ? v : void 0
				}), /* @__PURE__ */ W("div", {
					class: Z.times,
					children: [
						l && /* @__PURE__ */ W(Pr, { center: !0 }),
						!l && !u && _.length === 0 && /* @__PURE__ */ W("p", {
							class: Z.note,
							role: "status",
							children: O(m ? "No free times for this many people here. Try another month or fewer people." : "No free times here. Try another month, or contact us to find a time.", "minpin")
						}),
						r && !l && /* @__PURE__ */ W(va, {
							slots: b,
							selectedTime: i,
							onTimeSelect: o,
							isRange: d.show_end_time,
							plain: g === "week",
							labelOf: (e) => Er(e.time, d.show_end_time ? p(e) : null, d)
						})
					]
				})]
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/ui/Input.jsx
function xa({ label: e, error: t, id: n, ...r }) {
	let i = fi(), a = n || i;
	return /* @__PURE__ */ W("div", {
		class: K.fieldGroup,
		children: [
			e && /* @__PURE__ */ W("label", {
				class: `${K.label} ${r.required ? K.required : ""}`,
				for: a,
				children: e
			}),
			/* @__PURE__ */ W("input", {
				id: a,
				class: `${K.input} ${t ? K.inputError : ""}`,
				"aria-invalid": t ? "true" : void 0,
				"aria-describedby": t ? `${a}-error` : void 0,
				...r
			}),
			t && /* @__PURE__ */ W("p", {
				id: `${a}-error`,
				class: K.errorText,
				children: t
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/PhoneField.jsx
function Sa(e) {
	let t = new Intl.DisplayNames(ve || void 0, { type: "region" });
	return Object.entries(e).map(([e, n]) => ({
		value: e,
		name: t.of(e),
		code: n
	})).sort((e, t) => e.name.localeCompare(t.name, ve));
}
function Ca({ label: e, placeholder: t, phone: n, country: r, codes: i = {}, required: a, error: o, onChange: s }) {
	let c = fi(), l = I(() => Sa(i), [i]);
	function u(e) {
		let t = e.target.value;
		s({
			phone: t,
			...t.trim().startsWith("+") ? { phoneCountry: Cr(t, i, r) } : {}
		});
	}
	function d(e) {
		let t = n.trim(), a = i[r];
		s({
			phoneCountry: e.target.value,
			phone: a && t.startsWith(a) ? t.slice(a.length).trim() : t
		});
	}
	return /* @__PURE__ */ W("div", {
		class: K.fieldGroup,
		children: [
			/* @__PURE__ */ W("label", {
				class: `${K.label} ${a ? K.required : ""}`,
				for: c,
				children: e || O(a ? "Phone" : "Phone (optional)", "minpin")
			}),
			/* @__PURE__ */ W("div", {
				class: K.phone,
				children: [l.length > 0 && /* @__PURE__ */ W("span", {
					class: K.phoneCode,
					children: [/* @__PURE__ */ W("span", {
						"aria-hidden": "true",
						children: i[r] ? `${r} ${i[r]}` : "+"
					}), /* @__PURE__ */ W("select", {
						value: r || "",
						onChange: d,
						"aria-label": O("Country code", "minpin"),
						autoComplete: "off",
						children: [/* @__PURE__ */ W("option", {
							value: "",
							children: O("No country code", "minpin")
						}), l.map(({ value: e, name: t, code: n }) => /* @__PURE__ */ W("option", {
							value: e,
							children: `${t} (${n})`
						}, e))]
					})]
				}), /* @__PURE__ */ W("input", {
					id: c,
					type: "tel",
					autoComplete: "tel",
					value: n,
					onInput: u,
					placeholder: t,
					required: a,
					class: `${K.input} ${o ? K.inputError : ""}`,
					"aria-invalid": o ? "true" : void 0,
					"aria-describedby": o ? `${c}-error` : void 0
				})]
			}),
			o && /* @__PURE__ */ W("p", {
				id: `${c}-error`,
				class: K.errorText,
				children: o
			})
		]
	});
}
var wa = {
	wrap: "baf-account-opt-in-wrap",
	label: "baf-account-opt-in-label",
	hint: "baf-account-opt-in-hint"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/AccountOptIn.jsx
function Ta({ checked: e, onChange: t }) {
	let n = fi();
	return /* @__PURE__ */ W("div", {
		class: wa.wrap,
		children: [/* @__PURE__ */ W("label", {
			class: wa.label,
			children: [/* @__PURE__ */ W("input", {
				type: "checkbox",
				checked: e,
				"aria-describedby": n,
				onChange: (e) => t(e.target.checked)
			}), /* @__PURE__ */ W("span", { children: O("Create an account for me", "minpin") })]
		}), /* @__PURE__ */ W("p", {
			id: n,
			class: wa.hint,
			children: O("See your bookings on this site. If this email is new here, we’ll send you a link to choose a password.", "minpin")
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/CustomerInfo.jsx
function Ea({ field: e, hasLastName: t, customer: n, errors: r, onInput: i, onChange: a, phoneCodes: o }) {
	let { name: s, required: c } = e, l = e.placeholder || void 0, u = {
		onInput: i,
		placeholder: l,
		required: c
	};
	switch (s) {
		case "name": return /* @__PURE__ */ W(xa, {
			...u,
			label: e.label || O(t ? "First name" : "Full Name", "minpin"),
			autoComplete: t ? "given-name" : "name",
			value: n.name,
			error: r?.name
		});
		case "last_name": return /* @__PURE__ */ W(xa, {
			...u,
			label: e.label || O("Last name", "minpin"),
			autoComplete: "family-name",
			value: n.lastName || ""
		});
		case "email": return /* @__PURE__ */ W(xa, {
			...u,
			label: e.label || O("Email", "minpin"),
			type: "email",
			autoComplete: "email",
			value: n.email,
			error: r?.email
		});
		case "phone": return /* @__PURE__ */ W(Ca, {
			label: e.label,
			placeholder: l,
			required: c,
			phone: n.phone,
			country: n.phoneCountry,
			codes: o,
			error: r?.phone,
			onChange: a
		});
		default: return /* @__PURE__ */ W(xa, {
			...u,
			label: e.label || O("Notes", "minpin"),
			value: n.notes,
			placeholder: l || O("Any special requests...", "minpin")
		});
	}
}
function Da({ customer: e, errors: t, onChange: n, disabled: r, offerAccount: i, phoneCodes: a, contactFields: o = hr, children: s }) {
	let c = (e) => (t) => n({ [e]: t.target.value }), l = o.some(({ name: e }) => e === "last_name");
	return /* @__PURE__ */ W("div", {
		class: `${Z.group} ${r ? Z.groupDisabled : ""}`,
		children: [
			/* @__PURE__ */ W("h3", {
				class: Z.groupTitle,
				children: O("Your Details", "minpin")
			}),
			o.map((r) => /* @__PURE__ */ W(Ea, {
				field: r,
				hasLastName: l,
				customer: e,
				errors: t,
				phoneCodes: a,
				onChange: n,
				onInput: c(r.name === "last_name" ? "lastName" : r.name)
			}, r.name)),
			s,
			i && /* @__PURE__ */ W(Ta, {
				checked: e.createAccount === !0,
				onChange: (e) => n({ createAccount: e })
			}),
			/* @__PURE__ */ W("input", {
				type: "text",
				name: "website",
				value: e.website || "",
				onInput: c("website"),
				tabIndex: "-1",
				autoComplete: "off",
				"aria-hidden": "true",
				style: {
					position: "absolute",
					left: "-9999px",
					width: "1px",
					height: "1px",
					opacity: 0
				}
			})
		]
	});
}
var Oa = {
	heading: "baf-addon-fields-heading",
	paragraph: "baf-addon-fields-paragraph",
	help: "baf-addon-fields-help",
	star: "baf-addon-fields-star",
	group: "baf-addon-fields-group",
	option: "baf-addon-fields-option",
	srOnly: "baf-addon-fields-srOnly",
	date: "baf-addon-fields-date",
	day: "baf-addon-fields-day",
	month: "baf-addon-fields-month",
	year: "baf-addon-fields-year",
	partLabel: "baf-addon-fields-partLabel"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/BirthDateField.jsx
function ka({ id: e, name: t, notes: n, answer: r, about: i, wrong: a, target: o, onChange: s }) {
	let c = Dn(r), l = I(() => jn(ve), []), u = I(() => An(ve), []), d = {
		day: O("Day", "minpin"),
		month: O("Month", "minpin"),
		year: O("Year", "minpin")
	}, f = (t) => ({
		id: `${e}-${t}`,
		class: `${K.input} ${a ? K.inputError : ""}`,
		value: c[t],
		autoComplete: En[t],
		"aria-invalid": a ? "true" : void 0,
		"data-wrong": t === u[0] ? o : void 0
	});
	return /* @__PURE__ */ W("fieldset", {
		class: Oa.group,
		...i,
		children: [
			/* @__PURE__ */ W("legend", {
				class: K.label,
				children: t
			}),
			/* @__PURE__ */ W("div", {
				class: Oa.date,
				children: u.map((t) => /* @__PURE__ */ W("div", {
					class: Oa[t],
					children: [/* @__PURE__ */ W("label", {
						class: Oa.partLabel,
						for: `${e}-${t}`,
						children: d[t]
					}), t === "month" ? /* @__PURE__ */ W("select", {
						...f(t),
						onChange: (e) => s(On(r, t, e.target.value)),
						children: [/* @__PURE__ */ W("option", { value: "" }), l.map(({ value: e, label: t }) => /* @__PURE__ */ W("option", {
							value: e,
							children: t
						}, e))]
					}) : /* @__PURE__ */ W("input", {
						...f(t),
						type: "text",
						inputMode: "numeric",
						maxLength: t === "year" ? 4 : 2,
						onInput: (e) => {
							let n = On(r, t, e.target.value);
							e.target.value = Dn(n)[t], s(n);
						}
					})]
				}, t))
			}),
			n
		]
	});
}
var $ = {
	files: "baf-file-field-files",
	file: "baf-file-field-file",
	about: "baf-file-field-about",
	name: "baf-file-field-name",
	size: "baf-file-field-size",
	progress: "baf-file-field-progress",
	remove: "baf-file-field-remove",
	drop: "baf-file-field-drop",
	over: "baf-file-field-over",
	wrong: "baf-file-field-wrong",
	choose: "baf-file-field-choose",
	hint: "baf-file-field-hint",
	problems: "baf-file-field-problems",
	limits: "baf-file-field-limits",
	input: "baf-file-field-input",
	srOnly: "baf-file-field-srOnly"
}, Aa = {
	kb: (e) => k(O("%s KB", "minpin"), e),
	mb: (e) => k(O("%s MB", "minpin"), e)
};
function ja(e, t, n) {
	switch (e) {
		case "type": return k(O("“%1$s” was not attached. Use a file of these types: %2$s.", "minpin"), t, n.types.join(", "));
		case "size": return k(O("“%1$s” is too large. The limit is %2$s.", "minpin"), t, Tn(n.max_size, Aa));
		case "count": return k(O("Too many files. The limit is %d.", "minpin"), n.max_files);
		case "failed": return k(O("“%s” could not be uploaded. Check your connection and choose it again.", "minpin"), t);
		default: return `${t}: ${e.message}`;
	}
}
function Ma({ field: e, id: t, name: n, notes: r, files: i = [], state: a, target: o, client: s, onChange: c }) {
	let l = e.file, [u, d] = M([]), [f, p] = M(""), [m, h] = M(!1), g = F(null);
	function _(t) {
		t.length !== 0 && (d([]), p(""), xn({
			picked: [...t],
			field: e,
			attached: i,
			client: s,
			onChange: c,
			onProblem: (e, t) => d((n) => [...n, ja(e, t.name, l)]),
			onAttached: (e) => p(k(O("“%s” is attached.", "minpin"), e.name))
		}));
	}
	function v(e) {
		Sn(e, l, s), c((t) => t.filter((t) => t.id !== e.id)), d([]), p(k(O("“%s” is removed.", "minpin"), e.name)), g.current?.focus();
	}
	let y = [
		l.types.join(", "),
		k(O("up to %s", "minpin"), Tn(l.max_size, Aa)),
		l.max_files > 1 && k(O("files: up to %d", "minpin"), l.max_files)
	].filter(Boolean).join(" · ");
	return /* @__PURE__ */ W("div", {
		class: K.fieldGroup,
		children: [
			/* @__PURE__ */ W("label", {
				class: K.label,
				for: t,
				id: `${t}-label`,
				children: n
			}),
			i.length > 0 && /* @__PURE__ */ W("ul", {
				class: $.files,
				"aria-labelledby": `${t}-label`,
				children: i.map((e) => /* @__PURE__ */ W("li", {
					class: $.file,
					children: [/* @__PURE__ */ W("span", {
						class: $.about,
						children: [/* @__PURE__ */ W("span", {
							class: $.name,
							children: e.name
						}), e.key ? /* @__PURE__ */ W("span", {
							class: $.size,
							children: Tn(e.size, Aa)
						}) : /* @__PURE__ */ W("progress", {
							class: $.progress,
							max: 1,
							value: e.sent,
							"aria-label": k(O("Uploading “%s”", "minpin"), e.name)
						})]
					}), /* @__PURE__ */ W("button", {
						type: "button",
						class: $.remove,
						"aria-label": k(O("Remove “%s”", "minpin"), e.name),
						onClick: () => v(e),
						children: /* @__PURE__ */ W("svg", {
							width: "16",
							height: "16",
							viewBox: "0 0 16 16",
							fill: "none",
							stroke: "currentColor",
							"stroke-width": "1.75",
							"stroke-linecap": "round",
							"aria-hidden": "true",
							children: /* @__PURE__ */ W("path", { d: "m4 4 8 8M12 4l-8 8" })
						})
					})]
				}, e.id))
			}),
			/* @__PURE__ */ W("label", {
				class: `${$.drop} ${m ? $.over : ""} ${o === void 0 ? "" : $.wrong}`,
				onDragOver: (e) => {
					e.preventDefault(), h(!0);
				},
				onDragLeave: () => h(!1),
				onDrop: (e) => {
					e.preventDefault(), h(!1), _(e.dataTransfer.files);
				},
				children: [
					/* @__PURE__ */ W("input", {
						ref: g,
						id: t,
						type: "file",
						class: $.input,
						accept: l.accept,
						multiple: l.max_files > 1,
						...a,
						"aria-labelledby": `${t}-label ${t}-choose`,
						"data-wrong": o,
						"aria-describedby": [`${t}-limits`, a["aria-describedby"]].filter(Boolean).join(" "),
						onChange: (e) => {
							_(e.target.files), e.target.value = "";
						}
					}),
					/* @__PURE__ */ W("span", {
						id: `${t}-choose`,
						class: $.choose,
						children: l.max_files === 1 && i.length > 0 ? O("Replace the file", "minpin") : O("Choose a file", "minpin")
					}),
					/* @__PURE__ */ W("span", {
						class: $.hint,
						"aria-hidden": "true",
						children: O("or drop it here", "minpin")
					})
				]
			}),
			/* @__PURE__ */ W("p", {
				id: `${t}-limits`,
				class: $.limits,
				children: y
			}),
			/* @__PURE__ */ W("p", {
				role: "status",
				class: $.srOnly,
				children: f
			}),
			r,
			/* @__PURE__ */ W("div", {
				class: $.problems,
				role: "alert",
				children: u.map((e, t) => /* @__PURE__ */ W("p", {
					class: K.errorText,
					children: e
				}, t))
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/AddonFields.jsx
var Na = {
	text: { type: "text" },
	number: {
		type: "text",
		inputMode: "decimal"
	},
	date: { type: "date" },
	phone: {
		type: "tel",
		autoComplete: "tel"
	},
	email: {
		type: "email",
		autoComplete: "email"
	}
};
function Pa({ fields: e, client: t, answers: n, errors: r, onAnswer: i }) {
	return e.map((e) => /* @__PURE__ */ W(Fa, {
		field: e,
		client: t,
		answer: n[e.name],
		error: r[e.name],
		onAnswer: (t) => i(e.name, t)
	}, e.name));
}
function Fa({ field: e, client: t, answer: n, error: r, onAnswer: i }) {
	let a = fi();
	if (e.type === "heading") return /* @__PURE__ */ W("h4", {
		class: Oa.heading,
		children: e.label
	});
	if (e.type === "paragraph") return /* @__PURE__ */ W("p", {
		class: Oa.paragraph,
		children: e.label
	});
	let o = /* @__PURE__ */ W(b, { children: [e.label, e.required && /* @__PURE__ */ W("span", {
		class: Oa.star,
		"aria-hidden": "true",
		children: " *"
	})] }), s = /* @__PURE__ */ W(b, { children: [e.help && /* @__PURE__ */ W("p", {
		id: `${a}-help`,
		class: Oa.help,
		children: e.help
	}), r && /* @__PURE__ */ W("p", {
		id: `${a}-error`,
		class: K.errorText,
		children: r
	})] }), c = { "aria-describedby": [e.help && `${a}-help`, r && `${a}-error`].filter(Boolean).join(" ") || void 0 }, l = {
		...c,
		"aria-required": e.required ? "true" : void 0,
		"aria-invalid": r ? "true" : void 0
	}, u = r ? "" : void 0;
	if (e.type === "file") return /* @__PURE__ */ W(Ma, {
		field: e,
		id: a,
		name: o,
		notes: s,
		files: n,
		state: l,
		target: u,
		client: t,
		onChange: i
	});
	if (e.type === "birthdate") return /* @__PURE__ */ W(ka, {
		id: a,
		name: o,
		notes: s,
		answer: n,
		about: c,
		wrong: !!r,
		target: u,
		onChange: i
	});
	if (e.type === "checkbox") return /* @__PURE__ */ W("div", {
		class: K.fieldGroup,
		children: [/* @__PURE__ */ W("label", {
			class: Oa.option,
			children: [/* @__PURE__ */ W("input", {
				type: "checkbox",
				checked: n === !0,
				"data-wrong": u,
				...l,
				onChange: (e) => i(e.target.checked)
			}), /* @__PURE__ */ W("span", { children: o })]
		}), s]
	});
	if (e.type === "radio" || e.type === "checkboxes") {
		let t = e.type === "checkboxes", r = t ? n || [] : [n], d = (e, n) => i(t ? n ? [...r, e] : r.filter((t) => t !== e) : e);
		return /* @__PURE__ */ W("fieldset", {
			class: Oa.group,
			role: t ? void 0 : "radiogroup",
			...t ? c : l,
			children: [
				/* @__PURE__ */ W("legend", {
					class: K.label,
					children: [o, t && e.required && /* @__PURE__ */ W("span", {
						class: Oa.srOnly,
						children: [" ", O("(required)", "minpin")]
					})]
				}),
				e.options.map((e, n) => /* @__PURE__ */ W("label", {
					class: Oa.option,
					children: [/* @__PURE__ */ W("input", {
						type: t ? "checkbox" : "radio",
						name: a,
						value: e.value,
						checked: r.includes(e.value),
						"data-wrong": n === 0 ? u : void 0,
						onChange: (t) => d(e.value, t.target.checked)
					}), /* @__PURE__ */ W("span", { children: e.label })]
				}, e.value)),
				s
			]
		});
	}
	let d = {
		id: a,
		class: `${K.input} ${r ? K.inputError : ""}`,
		value: n || "",
		"data-wrong": u,
		...l,
		...e.placeholder ? { placeholder: e.placeholder } : {}
	};
	return /* @__PURE__ */ W("div", {
		class: K.fieldGroup,
		children: [
			/* @__PURE__ */ W("label", {
				class: K.label,
				for: a,
				children: o
			}),
			(e.type === "select" || e.type === "country") && /* @__PURE__ */ W("select", {
				...d,
				autoComplete: e.type === "country" ? "country" : void 0,
				onChange: (e) => i(e.target.value),
				children: [/* @__PURE__ */ W("option", {
					value: "",
					children: O("Choose…", "minpin")
				}), e.options.map((e) => /* @__PURE__ */ W("option", {
					value: e.value,
					children: e.label
				}, e.value))]
			}),
			e.type === "textarea" && /* @__PURE__ */ W("textarea", {
				...d,
				rows: 4,
				maxLength: e.max_length,
				onInput: (e) => i(e.target.value)
			}),
			Na[e.type] && /* @__PURE__ */ W("input", {
				...d,
				...Na[e.type],
				...e.format === "digits" ? { inputMode: "numeric" } : {},
				name: e.type === "date" ? e.name : void 0,
				maxLength: e.type === "text" ? e.max_length : void 0,
				onInput: (e) => i(e.target.value)
			}),
			s
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/Coupon.jsx
function Ia({ coupon: e, checking: t, onApply: n, onRemove: r, disabled: i, settings: a = {}, pending: o }) {
	let [s, c] = M(""), [l, u] = M(!1), [d, f] = M(null), p = F("");
	P(() => {
		if (o) return o.current = () => e || i || !s.trim() || s.trim() === p.current ? null : l ? Promise.resolve(!1) : m(), () => {
			o.current = null;
		};
	});
	async function m() {
		if (!s.trim()) return !0;
		u(!0), f(null);
		try {
			return await n(s.trim()), !0;
		} catch (e) {
			return p.current = s.trim(), f(nn(e)), !1;
		} finally {
			u(!1);
		}
	}
	return e ? /* @__PURE__ */ W("div", {
		class: Z.group,
		children: [/* @__PURE__ */ W("h3", {
			class: Z.groupTitle,
			children: O("Coupon", "minpin")
		}), /* @__PURE__ */ W("div", {
			class: Z.coupon,
			children: [
				/* @__PURE__ */ W("span", {
					class: Z.couponCode,
					children: e.code
				}),
				t ? /* @__PURE__ */ W("span", { children: O("Checking...", "minpin") }) : /* @__PURE__ */ W("span", {
					class: Z.couponOff,
					children: k(O("%s off", "minpin"), e.type === "percentage" ? `${e.amount}%` : Gt(e.amount, a))
				}),
				/* @__PURE__ */ W(q, {
					variant: "secondary",
					type: "button",
					onClick: r,
					children: O("Remove", "minpin")
				})
			]
		})]
	}) : /* @__PURE__ */ W("div", {
		class: `${Z.group} ${i ? Z.groupDisabled : ""}`,
		children: [/* @__PURE__ */ W("h3", {
			class: Z.groupTitle,
			children: O("Coupon", "minpin")
		}), /* @__PURE__ */ W("div", {
			class: Z.couponEntry,
			children: [/* @__PURE__ */ W("div", { children: /* @__PURE__ */ W(xa, {
				value: s,
				onInput: (e) => c(e.target.value),
				"aria-label": O("Coupon", "minpin"),
				placeholder: O("Enter coupon code", "minpin"),
				error: d
			}) }), /* @__PURE__ */ W(q, {
				variant: "secondary",
				type: "button",
				onClick: m,
				disabled: l || !s.trim(),
				children: O(l ? "Checking..." : "Apply", "minpin")
			})]
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/Payment.jsx
function La({ gateways: e }) {
	let t = O("Payment will be collected at the time of your appointment.", "minpin"), [n, r] = e;
	return n && !r && n.offline ? n.id !== "pay_on_site" && (t = [n.name, n.description].filter(Boolean).join(". ")) : n && (t = e.some(({ offline: e }) => e) ? O("You will choose how to pay right after you submit the booking.", "minpin") : O("You will pay online right after you submit the booking.", "minpin")), /* @__PURE__ */ W("div", {
		class: Z.group,
		children: [/* @__PURE__ */ W("h3", {
			class: Z.groupTitle,
			children: O("Payment", "minpin")
		}), /* @__PURE__ */ W("p", {
			class: Z.note,
			children: t
		})]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/field-groups/Confirmation.jsx
function Ra({ cart: e, services: t, employees: n, locations: r, showsCart: i = !0, coupon: a, customer: o, settings: s, onRemoveItem: c, onEditItem: l, onAdd: u, disabled: d }) {
	return /* @__PURE__ */ W("div", {
		class: `${Z.group} ${d ? Z.groupDisabled : ""}`,
		children: [
			/* @__PURE__ */ W("h3", {
				class: Z.groupTitle,
				children: O("Review & Confirm", "minpin")
			}),
			i && /* @__PURE__ */ W(Ci, {
				cart: e,
				services: t,
				employees: n,
				locations: r,
				coupon: a,
				settings: s,
				onRemoveItem: c,
				onEditItem: l,
				onAdd: u
			}),
			/* @__PURE__ */ W("div", {
				class: Z.customer,
				children: [
					/* @__PURE__ */ W("p", { children: /* @__PURE__ */ W("strong", { children: o.name }) }),
					/* @__PURE__ */ W("p", { children: o.email }),
					o.phone && /* @__PURE__ */ W("p", { children: o.phone }),
					o.notes && /* @__PURE__ */ W("p", { children: o.notes })
				]
			})
		]
	});
}
//#endregion
//#region src/Frontend/AppointmentForm/components/AppointmentForm.jsx
function za(e, t) {
	if (!t || t.length === 0) return e;
	let n = new Set(t);
	return e.filter((e) => n.has(e.id));
}
function Ba(e, t, n) {
	return n ? e.filter((e) => {
		let r = t[e.id];
		return !r || r.length === 0 || r.includes(n);
	}) : e;
}
function Va(e, t, n) {
	let r = /* @__PURE__ */ new Set();
	for (let i of t) {
		let t = n[i.id];
		if (!t || t.length === 0) return e;
		t.forEach((e) => r.add(e));
	}
	return e.filter((e) => r.has(e.id));
}
var Ha = 6, Ua = O("Please accept the terms to book.", "minpin"), Wa = {
	date: null,
	time: null,
	endTime: null,
	startGmt: null,
	endGmt: null,
	slotEmployeeId: null,
	slotLocationId: null
};
function Ga({ children: e, sheet: t = !0 }) {
	return /* @__PURE__ */ W("div", {
		class: G.root,
		children: /* @__PURE__ */ W("div", {
			class: G.frame,
			children: t ? /* @__PURE__ */ W("div", {
				class: X.sheet,
				children: e
			}) : e
		})
	});
}
function Ka({ container: e, inPopup: t = !1, choice: n = null, preview: r = null }) {
	let i = I(() => tn(), []), a = I(() => {
		let e = St(i.restBase);
		return r ? $n(e) : e;
	}, [i.restBase]), o = I(() => en(e), [e]), s = I(() => rn(a), [a]), c = I(() => dn(a), [a]), l = I(() => vn(a), [a]), u = I(() => pr({
		element: e,
		currency: i.settings.currency
	}), [e]), d = i.settings.phone_codes || {}, f = { phoneCountry: i.settings.phone_country || "" }, { effectiveLayout: p, view: m } = o, [h, g] = M(() => r ? null : zr()), [_, v] = M(() => r ? null : lr()), y = !!_ && !h?.failed;
	P(() => {
		h && Br(), h?.failed && u.paymentFailed(h.uid);
	}, []);
	let x = F(null);
	x.current || (x.current = Kt(o.layout.value.steps?.length || 4), x.current.actions.setCustomer(f));
	let S = x.current, [C, w] = M(i.settings.terms || null), [T, E] = M(null), ee = F(null), [te, ne] = M(r ? null : i.settings.bot_check || null), re = F(null), [ie, ae] = M(i.settings.form_fields || []), D = ht(i.settings.contact_fields || (i.settings.phone_required === !0 ? gr(hr) : hr)), [oe, se] = M({}), [ce, le] = M(0), ue = F(null), [de, fe] = M(0);
	P(() => {
		de > 0 && ue.current?.focus();
	}, [de]), P(() => {
		ue.current?.querySelector("[data-wrong]")?.focus();
	}, [ce]);
	function pe(e) {
		S.actions.goToStep(e), fe((e) => e + 1);
	}
	let me = F(!1), [he, ge] = M(null);
	function _e() {
		let e = o.prefills.value, t = s.services.value.find((t) => t.id === e.service_id);
		t && S.actions.addCartItem({
			...Mt(t, e.employee_id),
			employeeId: e.employee_id || null,
			locationId: e.location_id || null
		}), ge((!t || t.category_id === e.category_id) && e.category_id || null), me.current = !0;
	}
	async function ve() {
		if (await s.fetchAll(), s.error.value) {
			y || u.failed("catalog");
			return;
		}
		y || u.shown(s.services.value), o.catalogData.value = {
			employees: s.employees.value,
			locations: s.locations.value
		}, me.current || (_e(), xe && !y && !h && De(n || Wn(window.location.search)), r && await be());
	}
	P(() => {
		ve();
	}, []);
	let [ye, A] = M(!1);
	async function be() {
		if (S.cart.value.length === 0) {
			let { services: e } = Ee();
			S.actions.addCartItem(Mt(e.find((e) => e.employees?.length > 0) || e[0]));
		}
		let { serviceId: e, employeeId: t, locationId: n } = S.cart.value[0];
		await c.fetchSlots({
			serviceId: e,
			employeeId: t,
			locationId: n,
			...ze
		});
		let i = [...c.getDatesWithSlots()].sort(), a = i[Math.min(1, i.length - 1)];
		a && (it(a), at(c.getSlotsForDate(a)[2])), S.actions.setCustomer(Zn(D.value.some(({ name: e }) => e === "last_name"))), r.onSteps?.(p.value.steps.map(({ title: e }) => e)), A(!0);
	}
	P(() => {
		if (ye) {
			if (r.step === "done") {
				S.actions.setBookingResult({
					uid: "preview",
					status: "confirmed",
					totals: { total: S.totalPrice.value }
				}), S.actions.setStatus("success");
				return;
			}
			S.actions.setStatus("idle"), S.actions.goToStep(Math.min(r.step, p.value.steps.length - 1));
		}
	}, [ye, r?.step]);
	let [xe] = M(() => !r && document.querySelector(".minpin-appointment-form") === e), [Se, Ce] = M(null), [j, we] = M(0), Te = F(null);
	Te.current = De, P(() => xe ? Jn((e) => Te.current(e)) : void 0, [xe]), P(() => {
		if (j === 0) return;
		let n = window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;
		ue.current?.focus({ preventScroll: !0 }), t || e.scrollIntoView?.({
			behavior: n ? "auto" : "smooth",
			block: "start"
		});
	}, [j]);
	let Ee = () => ({
		services: s.services.value,
		employees: s.employees.value,
		locations: s.locations.value,
		employeeLocations: s.employeeLocations.value
	});
	function De(e) {
		let t = y || h || !["idle", "error"].includes(S.status.value) ? null : qn(e, Ee());
		if (!t) return !1;
		Lt();
		let { cart: n } = S.state.value, r = Ct && kt(n[S.activeIndex.value]) && n.length < 10;
		(n.length === 0 || r) && S.actions.addCartItem({
			serviceId: null,
			price: null,
			...Wa
		});
		let i = S.activeIndex.value, a = t.serviceId ? s.services.value.find((e) => e.id === t.serviceId) : null;
		return c.reset(), S.actions.updateCartItem(i, {
			...a ? Mt(a, t.employeeId) : {
				serviceId: null,
				price: null
			},
			employeeId: t.employeeId || null,
			locationId: t.locationId || null,
			...Wa
		}), ge(null), Re(null), Ce(t), S.actions.goToStep(Math.max(0, H("service_selection"))), we((e) => e + 1), !0;
	}
	let Oe = S.cart.value, ke = S.customer.value, Ae = S.activeIndex.value, N = Oe[Ae];
	je(() => {
		let e = N;
		o.selectionState.value = {
			selectedServiceId: e?.serviceId || null,
			selectedDateTime: e?.date && e?.time ? !0 : null,
			customerInfoFilled: ke.email ? !0 : null
		};
	}, [N, ke]), P(() => {
		u.cart(Oe, S.coupon.value, s.services.value);
	}, [Oe]);
	function Ne(e) {
		u.detailsStarted(S.cart.value, S.coupon.value, s.services.value, S.totalPrice.value), S.actions.setCustomer(e);
	}
	let { steps: Pe } = p.value, Fe = Pe[S.currentStep.value]?.fieldGroups || [], Ie = Fe.includes("date_time"), L = gn(a, S, Fe.includes("coupon") || Fe.includes("confirmation") || S.currentStep.value === Pe.length - 1), [Le, Re] = M(null), ze = un(on(i.settings.timezone));
	P(() => {
		let e = N?.date, [t, n] = (e || "").split("-").map(Number);
		Re(Ie && e >= ze.dateTo ? [t, n - 1] : null);
	}, [Ie]), P(() => {
		N?.serviceId && (c.fetchSlots({
			serviceId: N.serviceId,
			employeeId: N.employeeId,
			locationId: N.locationId,
			...Le ? cn(...Le) : ze
		}), c.retry());
	}, [
		Ie,
		N?.serviceId,
		N?.employeeId,
		N?.locationId
	]);
	let Be = N?.serviceId ? s.services.value.find((e) => e.id === N.serviceId) : null, Ve = za(s.employees.value, Be?.employees), R = za(s.locations.value, Be?.locations), He = Ba(Ve, s.employeeLocations.value, N?.locationId), Ue = Ve.filter((e) => e.id === N?.employeeId), We = Va(R, Ue.length > 0 ? Ue : Ve, s.employeeLocations.value);
	P(() => {
		if (!N) return;
		let e = S.activeIndex.value;
		N.employeeId && !He.some((e) => e.id === N.employeeId) && S.actions.updateCartItem(e, {
			employeeId: null,
			price: z({
				...N,
				employeeId: null
			}),
			capacity: jt(Be, null, N.capacity)
		}), N.locationId && !We.some((e) => e.id === N.locationId) && S.actions.updateCartItem(e, { locationId: null });
	}, [
		Ae,
		N?.serviceId,
		N?.employeeId,
		N?.locationId
	]);
	let z = (e) => Et(s.services.value.find((t) => t.id === e?.serviceId), e?.employeeId) ?? e?.price, Ge = Oe.filter((e, t) => t !== Ae && kt(e)), Ke = (e) => (t) => Ft(t, Be, Ge, s.services.value, e), qe = Ke(N?.capacity), Je = (e) => an(e.endGmt, c.timezone.value).time, Ye = (i.settings.categories || []).filter((e) => s.services.value.some((t) => t.category_id === e.id)), Xe = Ye.some((e) => e.id === he) ? he : null, B = !o.hidesCategory && Ye.length > 1 && (s.services.value.length > Ha || !!o.prefills.value.category_id), V = Xe ? s.services.value.filter((e) => e.category_id === Xe) : s.services.value;
	function Ze(e) {
		ge(e), e && Be && Be.category_id !== e && S.actions.updateCartItem(S.activeIndex.value, {
			serviceId: null,
			price: null,
			...Wa
		});
	}
	function Qe(e) {
		let t = S.activeIndex.value, { date: n, time: r } = S.cart.value[t];
		if (S.actions.updateCartItem(t, { capacity: e }), !r) return;
		let i = c.getSlotsForDate(n, Ke(e)).find((e) => e.time === r);
		i ? at(i) : S.actions.updateCartItem(t, {
			...Wa,
			date: n,
			price: z(S.cart.value[t])
		});
	}
	let $e = () => Ce((e) => e?.employeeId || e?.locationId ? null : e), et = Me((e) => {
		let t = s.services.value.find((t) => t.id === e);
		if (!t) return;
		let n = S.cart.value, r = S.activeIndex.value;
		n[r]?.serviceId !== e && (c.reset(), n.length === 0 ? S.actions.addCartItem(Mt(t)) : S.actions.updateCartItem(r, {
			...Mt(t, n[r]?.employeeId),
			...Wa
		}));
	}, []), nt = Me((e) => {
		$e();
		let t = S.activeIndex.value;
		c.reset();
		let n = S.cart.value[t], r = s.services.value.find((e) => e.id === n?.serviceId);
		S.actions.updateCartItem(t, {
			employeeId: e,
			...Wa,
			price: z({
				...n,
				employeeId: e
			}),
			capacity: jt(r, e, n?.capacity)
		});
	}, []), rt = Me((e) => {
		$e();
		let t = S.activeIndex.value;
		c.reset(), S.actions.updateCartItem(t, {
			locationId: e,
			...Wa,
			price: z(S.cart.value[t])
		});
	}, []), it = Me((e) => {
		let t = S.activeIndex.value;
		S.actions.updateCartItem(t, {
			...Wa,
			date: e,
			price: z(S.cart.value[t])
		});
	}, []), at = Me((e) => {
		let t = S.activeIndex.value;
		S.actions.updateCartItem(t, {
			time: e.time,
			endTime: Je(e),
			startGmt: e.startGmt,
			endGmt: e.endGmt,
			price: e.price ?? z(S.cart.value[t]),
			slotEmployeeId: e.employeeId,
			slotLocationId: e.locationId
		});
	}, []), ot = Me((e, t) => {
		Re([e, t]);
		let n = S.cart.value[S.activeIndex.value];
		n?.serviceId && c.fetchSlots({
			serviceId: n.serviceId,
			employeeId: n.employeeId,
			locationId: n.locationId,
			...cn(e, t)
		});
	}, []), st = I(() => tt(() => {
		let e = p.value.steps[S.currentStep.value];
		if (!e) return "";
		let t = e.fieldGroups, n = S.cart.value[S.activeIndex.value];
		for (let e of t) {
			if (e === "service_selection" && !n?.serviceId) return O("Choose a service", "minpin");
			if (e === "date_time" && (!n?.date || !n?.time)) return n?.date ? O("Choose a time", "minpin") : O("Choose a day and a time", "minpin");
			if (e === "customer_info") {
				let e = S.customer.value;
				if (!vr(D.value, e)) return O("Fill in the required fields", "minpin");
				let t = Pn(e.email, { type: "email" }) || Sr(e, d);
				if (t) return t;
			}
		}
		return "";
	}), []), ct = S.currentStep.value === p.value.steps.length - 1 && !!S.coupon.value && !mn(S.coupon.value, S.cart.value), [lt, ut] = M(null), dt = I(() => tt(() => {
		let e = S.customer.value;
		return {
			email: e.email ? Pn(e.email, { type: "email" }) : null,
			phone: Sr(e, d)
		};
	}), []), ft = Rn(ie, Oe.map((e) => e.serviceId)), pt = ke.answers || {};
	function mt(e, t) {
		let n = S.customer.value.answers || {}, r = typeof t == "function" ? t(n[e] || []) : t;
		Ne({ answers: {
			...n,
			[e]: r
		} }), Cn(r) || se(({ [e]: t, ...n }) => n);
	}
	function gt(e) {
		S.actions.goToStep(H("customer_info")), se(e), le((e) => e + 1);
	}
	function _t() {
		let e = Bn(ft, pt);
		return ue.current?.querySelectorAll("input[type=date]").forEach((t) => {
			t.validity.badInput && (e[t.name] = O("Enter a date", "minpin"));
		}), Object.keys(e).length === 0 ? !1 : (gt(e), !0);
	}
	function vt({ received_url: e }) {
		e && window.location.assign(e);
	}
	async function yt() {
		if (!(S.status.value === "submitting" || _t())) {
			if (C && !S.customer.value.termsAccepted) {
				E(Ua), ee.current?.focus();
				return;
			}
			S.actions.setStatus("submitting");
			try {
				let e = S.customer.value, t = re.current ? await re.current.token() : null, n = await l.submitBooking(S.cart.value, e, S.coupon.value, Hn(ft, pt), t);
				u.booked(n, S.cart.value, S.coupon.value, s.services.value), S.actions.setBookingResult(n), S.actions.setStatus("success"), n.payment?.required || vt(n);
			} catch (e) {
				if (u.failed("booking"), e.status && re.current?.reset(), e.code === "minpin_bot_check_failed" && e.data?.bot_check && ne(e.data.bot_check), e.code === "minpin_reservation_unavailable") {
					xt((e.data?.errors || []).map((e) => e.reservation_index));
					return;
				}
				if (e.code === "minpin_terms_not_accepted") {
					e.data?.terms && w(e.data.terms), S.actions.setCustomer({ termsAccepted: !1 }), E(Ua), S.actions.setStatus("idle");
					return;
				}
				e.code === "minpin_form_fields_invalid" && (ae(e.data.fields), Object.keys(e.data.errors).length > 0 && gt(e.data.errors)), (e.code === "minpin_contact_fields_invalid" || e.code === "minpin_phone_required") && (D.value = e.code === "minpin_phone_required" ? gr(D.value) : e.data.fields, pe(H("customer_info"))), e.code === "minpin_coupon_invalid" && L.remove(), S.actions.setStatus("error", nn(e));
			}
		}
	}
	function bt(e, t = null) {
		cr(), t || u.paid(S.bookingResult.value?.uid ?? _?.uid);
		let n = {
			...S.bookingResult.value,
			status: e,
			payment: null,
			paysLater: t
		};
		S.actions.setBookingResult(n), S.actions.setStatus("success"), t?.instructions || vt(n);
		let r = h?.uid ?? _?.uid;
		S.cart.value.length === 0 && r && a.get(`/bookings/public/${r}`).then((e) => {
			S.actions.setBookingResult({
				...S.bookingResult.value,
				...e,
				payment: null
			});
		}).catch(() => {});
	}
	let H = (e) => p.value.steps.findIndex((t) => t.fieldGroups.includes(e));
	function xt(e) {
		let t = S.cart.value, n = e.filter((e) => t[e]);
		n.length === 0 && n.push(S.activeIndex.value), n.forEach((e) => S.actions.updateCartItem(e, {
			...Wa,
			date: t[e].date,
			price: z(t[e])
		})), S.actions.setActiveItem(n[0]);
		let { date: r, serviceId: i, employeeId: a, locationId: o } = t[n[0]];
		c.clearCache(), c.fetchSlots({
			serviceId: i,
			employeeId: a,
			locationId: o,
			...ln(r)
		}), pe(H("date_time"));
		let l = s.services.value.find((e) => e.id === i)?.name;
		S.actions.setStatus("error", t.length > 1 && l ? k(O("The time for “%s” is no longer available. Please choose another one.", "minpin"), l) : O("This time is no longer available. Please choose another one.", "minpin"));
	}
	let Ct = i.settings.multibooking_enabled === !0 && H("service_selection") >= 0 && H("date_time") >= 0, wt = F(null), Tt = F(null);
	function Dt(e) {
		Lt();
		let t = S.currentStep.value;
		Tt.current = t > H("date_time") ? t : null, S.actions.setActiveItem(e), ge(null), pe(Math.max(0, H(H("service_selection") >= 0 ? "service_selection" : "date_time")));
	}
	function Pt() {
		Lt(), Ce(null), wt.current = S.currentStep.value, S.actions.addCartItem({
			serviceId: null,
			price: null,
			...Wa
		}), Re(null), pe(H("service_selection"));
	}
	function U(e) {
		Lt();
		let t = !kt(S.cart.value[e]);
		S.actions.removeCartItem(e);
		let n = Tt.current ?? (t ? wt.current : null), r = n !== null && S.cart.value.every(kt);
		pe(r ? n : S.currentStep.value), r && (wt.current = Tt.current = null);
	}
	function It() {
		let e = S.currentStep.value, t = (e) => H(e.serviceId ? "date_time" : "service_selection"), n = S.cart.value.findIndex((n) => !kt(n) && t(n) >= 0 && t(n) <= e);
		return n < 0 ? !1 : (S.actions.setActiveItem(n), pe(t(S.cart.value[n])), !0);
	}
	function Lt() {
		L.clearNotice(), S.status.value === "error" && S.actions.setStatus("idle");
	}
	function Rt() {
		Lt(), S.actions.prevStep();
	}
	let zt = F(null);
	function Vt() {
		if (st.value) {
			ut(S.currentStep.value), [...ue.current?.querySelectorAll("input:required, input[aria-invalid=true]") || []].find((e) => e.value.trim() === "" || e.getAttribute("aria-invalid") === "true")?.focus();
			return;
		}
		ut(null);
		let e = zt.current?.();
		if (!e) {
			Ht();
			return;
		}
		let t = S.currentStep.value;
		e.then((e) => {
			e && S.currentStep.value === t && Ht();
		});
	}
	function Ht() {
		if (It()) {
			Lt();
			return;
		}
		S.currentStep.value === p.value.steps.length - 1 ? yt() : (!Fe.includes("customer_info") || !_t()) && (Lt(), Ie && Tt.current !== null ? (pe(Tt.current), Tt.current = null) : S.actions.nextStep());
	}
	function Ut() {
		let { name: e, email: t, phone: n, phoneCountry: r } = S.customer.value;
		S.actions.reset(), S.actions.setCustomer({
			name: e,
			email: t,
			phone: n,
			phoneCountry: r
		}), c.reset(), L.clearNotice(), E(null), se({}), Re(null), g(null), v(null), Ce(null), wt.current = Tt.current = null, _e(), u.restart(), u.shown(s.services.value), fe((e) => e + 1);
	}
	function Gt() {
		let e = (e, t) => e.find((e) => e.id === t)?.name;
		return (Oe.length > 0 ? Oe : (S.bookingResult.value?.reservations || []).map((e) => {
			let { date: t, time: n } = an(e.start, i.settings.timezone);
			return {
				serviceId: e.service_id,
				date: t,
				time: n,
				endTime: an(e.end, i.settings.timezone).time,
				startGmt: e.start,
				endGmt: e.end
			};
		})).map((t) => {
			let n = s.services.value.find((e) => e.id === t.serviceId), r = s.locations.value.find((e) => e.id === (t.locationId || t.slotLocationId));
			return {
				...t,
				title: n?.name || O("Appointment", "minpin"),
				location: [r?.name, r?.address].filter(Boolean).join(", "),
				details: [
					e(s.employees.value, t.employeeId || t.slotEmployeeId),
					[r?.name, r?.address].filter(Boolean).join(", "),
					t.capacity > 1 ? Nt(n, t.capacity) : null
				].filter(Boolean)
			};
		});
	}
	let { labels: qt } = o, Jt = m.layout === "summary", Yt = At(Be, N?.employeeId), Xt = Yt.max > 1 ? {
		label: Be.quantity_label || O("Number of people", "minpin"),
		value: N.capacity,
		...Yt
	} : null, Zt = Se ? [s.employees.value.find((e) => e.id === Se.employeeId)?.name, s.locations.value.find((e) => e.id === Se.locationId)?.name].filter(Boolean) : [];
	function Qt(e) {
		let t = (p.value.disabledGroups || []).includes(e);
		switch (e) {
			case "service_selection": return /* @__PURE__ */ W(b, { children: [Se && /* @__PURE__ */ W(Ni, {
				names: Zt,
				onShowAll: () => {
					Ce(null), fe((e) => e + 1);
				}
			}), /* @__PURE__ */ W(Ji, {
				view: m,
				unfolded: !!r,
				services: Se ? Kn(Se, Ee()) : V,
				employees: s.employees.value,
				labels: qt,
				category: B && !Se ? {
					options: Ye,
					value: Xe,
					onChange: Ze
				} : void 0,
				selectedId: N?.serviceId,
				onSelect: et,
				settings: i.settings,
				disabled: t
			}, `${Ae} ${Se ? "linked" : ""}`)] });
			case "employee_selection": return /* @__PURE__ */ W(Xi, {
				employees: He,
				service: Be,
				settings: i.settings,
				selectedId: N?.employeeId,
				onSelect: nt,
				label: qt.employee,
				dropdown: m.choices === "dropdown",
				disabled: t
			});
			case "location_selection": return /* @__PURE__ */ W(Zi, {
				locations: We,
				selectedId: N?.locationId,
				onSelect: rt,
				label: qt.location,
				dropdown: m.choices === "dropdown",
				disabled: t
			});
			case "date_time": return /* @__PURE__ */ W(ba, {
				calendar: m.calendar,
				settings: i.settings,
				title: qt.date,
				endOf: Je,
				people: Xt,
				onPeople: Qe,
				today: on(i.settings.timezone),
				getDatesWithSlots: () => c.getDatesWithSlots(qe),
				getSlotsForDate: (e) => c.getSlotsForDate(e, qe),
				selectedDate: N?.date,
				selectedTime: N?.time,
				onDateSelect: it,
				onTimeSelect: at,
				onMonthChange: ot,
				openedMonth: Le && cn(...Le).dateFrom.slice(0, 7),
				loading: c.loading.value,
				disabled: t
			}, Ae);
			case "customer_info": return /* @__PURE__ */ W(Da, {
				customer: S.customer.value,
				errors: dt.value,
				onChange: Ne,
				disabled: t,
				offerAccount: i.settings.account_opt_in === !0,
				phoneCodes: d,
				contactFields: D.value,
				children: /* @__PURE__ */ W(Pa, {
					fields: ft,
					client: a,
					answers: pt,
					errors: oe,
					onAnswer: mt
				})
			});
			case "coupon": return /* @__PURE__ */ W(Ia, {
				coupon: L.coupon,
				checking: L.checking,
				onApply: L.apply,
				onRemove: L.remove,
				disabled: t,
				settings: i.settings,
				pending: zt
			});
			case "payment": return /* @__PURE__ */ W(La, { gateways: ci(i.settings) && parseFloat(S.totalPrice.value) > 0 ? oi(i.settings) : [] });
			case "confirmation": return /* @__PURE__ */ W(Ra, {
				showsCart: !Jt,
				employees: s.employees.value,
				locations: s.locations.value,
				cart: S.cart.value,
				services: s.services.value,
				coupon: L.checking ? null : L.coupon,
				customer: {
					...S.customer.value,
					name: yr(S.customer.value),
					phone: xr(S.customer.value, d)
				},
				settings: i.settings,
				onRemoveItem: U,
				onEditItem: Dt,
				onAdd: Ct ? Pt : void 0,
				disabled: t
			});
			default: return null;
		}
	}
	if (h?.uid && !h.failed && S.status.value !== "success") return /* @__PURE__ */ W(Ga, { children: /* @__PURE__ */ W(Vr, {
		apiClient: a,
		uid: h.uid,
		settings: i.settings,
		returned: !0,
		onDone: bt,
		onPhase: (e) => {
			e === "closed" && u.paymentFailed(h.uid);
		}
	}) });
	if (y && S.status.value !== "success") return /* @__PURE__ */ W(Ga, { children: /* @__PURE__ */ W(ui, {
		apiClient: a,
		payment: _,
		settings: i.settings,
		onDone: bt,
		events: u
	}) });
	if (s.loading.value) return /* @__PURE__ */ W(Ga, { children: /* @__PURE__ */ W(Pr, { center: !0 }) });
	if (S.status.value === "success") {
		let e = S.bookingResult.value;
		if (e?.payment?.required && oi(i.settings).length > 0) {
			let { email: t } = S.customer.value, n = yr(S.customer.value);
			return /* @__PURE__ */ W(Ga, { children: /* @__PURE__ */ W(li, {
				apiClient: a,
				uid: e.uid,
				due: {
					...e.payment,
					total: e.totals?.total
				},
				settings: i.settings,
				customer: {
					name: n,
					email: t,
					phone: xr(S.customer.value, d)
				},
				onDone: bt,
				events: u
			}) });
		}
		return /* @__PURE__ */ W(Ga, { children: /* @__PURE__ */ W(ji, {
			booking: e,
			visits: Gt(),
			email: S.customer.value.email,
			asksAccount: S.customer.value.createAccount === !0,
			settings: i.settings,
			onAgain: Ut
		}) });
	}
	let $t = Ct && Oe.length > 1 && wt.current !== null && !kt(N), sn = Ct && !Fe.includes("confirmation") && Oe.length > 1, fn = Ct && !Jt && !sn && !Fe.includes("confirmation") && kt(N), pn = s.error.value, hn = pn || (Ie ? c.error.value : null), _n = S.status.value === "submitting", yn = L.checking ? null : L.coupon, bn = Fe.filter((e) => !p.value.disabledGroups.includes(e)), xn = (e, t) => e.find((e) => e.id === t)?.name, Sn = Ot(Oe), wn = Sn.map((e) => xn(s.services.value, e.serviceId)), Tn = Sn.length > 0 && !sn && !Fe.includes("confirmation") ? {
		title: `${wn.join(", ")}, ${Wt(Bt(Sn, yn, s.services.value).total, i.settings)}`,
		when: Sn.length === 1 && kt(Sn[0]) ? xi(Sn[0], i.settings) : null
	} : void 0;
	function En({ fieldGroups: e }) {
		let t = Sn.length === 1 ? Sn[0] : null, n = {
			service_selection: () => wn.join(", "),
			employee_selection: () => t && xn(s.employees.value, t.employeeId),
			location_selection: () => t && xn(s.locations.value, t.locationId),
			date_time: () => Sn.filter(kt).map((e) => xi(e, i.settings)).join("; "),
			customer_info: () => [yr(S.customer.value), S.customer.value.email].filter(Boolean).join(", "),
			coupon: () => yn?.code
		};
		return e.map((e) => n[e]?.()).filter(Boolean).join(", ");
	}
	let Dn = (e) => /* @__PURE__ */ W(Ci, {
		title: e,
		cart: Oe,
		services: s.services.value,
		employees: s.employees.value,
		locations: s.locations.value,
		coupon: yn,
		settings: i.settings,
		onRemoveItem: U,
		onEditItem: Dt,
		onAdd: Ct ? Pt : void 0
	});
	function On(e) {
		Lt(), pe(e);
	}
	return /* @__PURE__ */ W(Ga, {
		sheet: !1,
		children: /* @__PURE__ */ W(Li, {
			steps: p.value.steps,
			currentStep: S.currentStep.value,
			layout: m.layout,
			onPrev: Rt,
			onNext: Vt,
			onStep: On,
			canProceed: !ct,
			missing: st.value,
			hint: lt === S.currentStep.value ? st.value : "",
			isSubmitting: _n,
			contentRef: ue,
			note: Tn,
			valueOf: En,
			aside: Jt && (Sn.length > 0 ? Dn(O("Your booking", "minpin")) : /* @__PURE__ */ W(b, { children: [/* @__PURE__ */ W("div", {
				class: J.summaryTitle,
				children: O("Your booking", "minpin")
			}), /* @__PURE__ */ W("p", {
				class: J.note,
				children: O("What you choose will be listed here.", "minpin")
			})] })),
			top: /* @__PURE__ */ W(b, { children: [
				qt.title && /* @__PURE__ */ W("h2", {
					class: G.title,
					children: qt.title
				}),
				$t && /* @__PURE__ */ W("div", {
					class: G.adding,
					children: [/* @__PURE__ */ W("span", { children: O("One more service", "minpin") }), /* @__PURE__ */ W("button", {
						type: "button",
						class: K.link,
						onClick: () => U(Ae),
						children: O("Continue without it", "minpin")
					})]
				}),
				h?.failed && /* @__PURE__ */ W("div", {
					class: G.error,
					role: "alert",
					children: O("The payment did not go through, so the booking is not confirmed. Please book again or contact us.", "minpin")
				}),
				S.error.value && /* @__PURE__ */ W("div", {
					class: G.error,
					role: "alert",
					children: S.error.value
				}),
				L.notice && /* @__PURE__ */ W("div", {
					class: G.error,
					role: "alert",
					children: L.notice
				}),
				hn && /* @__PURE__ */ W("div", {
					class: G.error,
					role: "alert",
					children: [/* @__PURE__ */ W("p", {
						class: G.errorText,
						children: hn
					}), /* @__PURE__ */ W(q, {
						variant: "secondary",
						type: "button",
						onClick: pn ? ve : c.retry,
						children: O("Try again", "minpin")
					})]
				})
			] }),
			children: [
				(bn.length > 0 ? bn : Fe).map((e) => /* @__PURE__ */ W("div", { children: Qt(e) }, e)),
				sn && !Jt && Dn(O("Your services", "minpin")),
				fn && /* @__PURE__ */ W("button", {
					type: "button",
					class: K.link,
					onClick: Pt,
					children: O("Add another service", "minpin")
				}),
				C && S.currentStep.value === Pe.length - 1 && /* @__PURE__ */ W(mi, {
					terms: C,
					inputRef: ee,
					error: T,
					checked: ke.termsAccepted === !0,
					disabled: _n,
					onChange: (e) => {
						E(null), S.actions.setCustomer({ termsAccepted: e });
					}
				}),
				te && S.currentStep.value === Pe.length - 1 && /* @__PURE__ */ W(_i, {
					check: te,
					control: re
				}, te.id)
			]
		})
	});
}
var qa = {
	opener: "baf-popup-opener",
	dialog: "baf-popup-dialog",
	window: "baf-popup-window",
	close: "baf-popup-close",
	bafRise: "baf-popup-bafRise"
};
//#endregion
//#region src/Frontend/AppointmentForm/components/FormLauncher.jsx
function Ja({ container: e, text: t }) {
	let [n] = M(() => document.querySelector(".minpin-appointment-form") === e), [r] = M(() => !!lr() || n && Object.keys(Wn(window.location.search)).length > 0), [i, a] = M(null), [o, s] = M(r), c = F(r), l = F(null);
	function u() {
		c.current = !0, s(!0), l.current.open || l.current.showModal();
	}
	return P(() => {
		r && u();
	}, []), P(() => n ? Jn((e) => {
		let t = !c.current;
		return t && a(e), u(), t;
	}) : void 0, [n]), /* @__PURE__ */ W(b, { children: [/* @__PURE__ */ W(q, {
		type: "button",
		className: qa.opener,
		onClick: u,
		children: t || O("Book now", "minpin")
	}), /* @__PURE__ */ W("dialog", {
		ref: l,
		class: qa.dialog,
		"aria-label": t || O("Book now", "minpin"),
		onClick: (e) => {
			e.target === l.current && l.current.close();
		},
		children: /* @__PURE__ */ W("div", {
			class: qa.window,
			children: [/* @__PURE__ */ W("button", {
				type: "button",
				class: qa.close,
				onClick: () => l.current.close(),
				"aria-label": O("Close", "minpin"),
				children: /* @__PURE__ */ W(yi, { name: "close" })
			}), o && /* @__PURE__ */ W(Ka, {
				container: e,
				inPopup: !0,
				choice: i
			})]
		})
	})] });
}
//#endregion
//#region src/Frontend/AppointmentForm/index.jsx
function Ya(e, t) {
	return me(/* @__PURE__ */ W(Ka, {
		container: e,
		preview: t
	}), e), () => me(null, e);
}
function Xa() {
	document.querySelectorAll(".minpin-appointment-form").forEach((e) => {
		let { view: t, labels: n } = Qt(e.getAttribute("data-config") || "{}");
		me(t.open === "popup" ? /* @__PURE__ */ W(Ja, {
			container: e,
			text: n.button_text
		}) : /* @__PURE__ */ W(Ka, { container: e }), e);
	});
}
document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", Xa) : Xa();
//#endregion
export { Ya as showPreview };
