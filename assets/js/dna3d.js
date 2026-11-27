/* GlucoGen DNA helix renderer (Three.js).
   A stylized B-DNA like double helix (10.5 bp per turn) built from the stored sequence.
   It is an educational visualization linked to sequence annotations, not a molecular model
   computed from the sequence. */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const NT = { A: 0x0D9488, T: 0xE11D48, C: 0x2563EB, G: 0xD97706, N: 0x94A3B8 };
const COMP = { A: 'T', T: 'A', C: 'G', G: 'C' };
const BP_PER_TURN = 10.5;
const RISE = 0.34;
const RADIUS = 1.0;

export class DnaHelix {
  constructor(container, opts = {}) {
    this.container = container;
    this.opts = Object.assign({ window: 140, interactive: true, autoRotate: true, horizontal: true, background: null, onSelect: null, onHover: null, compact: false }, opts);
    this.sequence = (opts.sequence || '').toUpperCase();
    this.variants = opts.variants || [];
    this.start = 1;
    this.selected = null;
    this.spinAngle = 0;
    this.reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    this.spin = this.opts.autoRotate;
    this._init();
  }

  _init() {
    const w = this.container.clientWidth || 600, h = this.container.clientHeight || 480;
    this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    this.renderer.setSize(w, h);
    this.container.appendChild(this.renderer.domElement);

    this.scene = new THREE.Scene();
    this.camera = new THREE.PerspectiveCamera(40, w / h, 0.1, 500);
    this.root = new THREE.Group();
    this.scene.add(this.root);
    if (this.opts.horizontal) this.root.rotation.z = Math.PI / 2;
    this.root.rotation.x = this.opts.horizontal ? 0.18 : 0.12;

    this.scene.add(new THREE.AmbientLight(0xffffff, 0.55));
    const key = new THREE.DirectionalLight(0xffffff, 1.1); key.position.set(6, 10, 12); this.scene.add(key);
    const rim = new THREE.PointLight(0x2DD4BF, 30, 60); rim.position.set(-10, -6, 6); this.scene.add(rim);
    const rim2 = new THREE.PointLight(0x60A5FA, 30, 60); rim2.position.set(10, 6, -8); this.scene.add(rim2);

    if (this.opts.interactive) {
      this.controls = new OrbitControls(this.camera, this.renderer.domElement);
      this.controls.enableDamping = true;
      this.controls.dampingFactor = 0.08;
      this.controls.minDistance = 6;
      this.controls.maxDistance = 70;
      this.controls.enablePan = true;
      this.raycaster = new THREE.Raycaster();
      this.pointer = new THREE.Vector2();
      this.renderer.domElement.addEventListener('pointermove', (e) => this._hover(e));
      this.renderer.domElement.addEventListener('click', (e) => this._click(e));
    }
    this._ro = new ResizeObserver(() => this.resize());
    this._ro.observe(this.container);
    this.build();
    this.resetView();
    this._animate();
  }

  setWindow(start) {
    const max = Math.max(1, this.sequence.length - this.opts.window + 1);
    this.start = Math.min(Math.max(1, Math.round(start)), max);
    this.build();
  }

  focusPosition(pos) {
    this.selected = pos;
    if (pos < this.start || pos >= this.start + this.opts.window) this.setWindow(pos - Math.floor(this.opts.window / 2));
    else this.build();
  }

  build() {
    if (this.helix) { this.root.remove(this.helix); this._dispose(this.helix); }
    const g = new THREE.Group();
    this.helix = g;
    this.pickables = [];
    const seq = this.sequence;
    const from = this.start, to = Math.min(seq.length, this.start + this.opts.window - 1);
    const n = to - from + 1;
    if (n <= 0) return;
    const offset = (n * RISE) / 2;
    const varMap = new Map(this.variants.map((v) => [Number(v.position), v]));

    const strandA = [], strandB = [];
    for (let i = 0; i < n; i++) {
      const ang = (i / BP_PER_TURN) * Math.PI * 2;
      const y = i * RISE - offset;
      strandA.push(new THREE.Vector3(Math.cos(ang) * RADIUS * 1.6, y, Math.sin(ang) * RADIUS * 1.6));
      // minor groove offset gives the recognisable asymmetric helix
      const angB = ang + Math.PI * 0.78;
      strandB.push(new THREE.Vector3(Math.cos(angB) * RADIUS * 1.6, y, Math.sin(angB) * RADIUS * 1.6));
    }
    const backboneMat = (c) => new THREE.MeshStandardMaterial({ color: c, roughness: 0.35, metalness: 0.25, emissive: c, emissiveIntensity: 0.12 });
    if (n > 2) {
      g.add(new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(strandA), n * 3, 0.13, 8, false), backboneMat(0x99F6E4)));
      g.add(new THREE.Mesh(new THREE.TubeGeometry(new THREE.CatmullRomCurve3(strandB), n * 3, 0.13, 8, false), backboneMat(0xBFDBFE)));
    }
    const sphere = new THREE.SphereGeometry(0.2, 14, 10);
    const rungGeo = new THREE.CylinderGeometry(0.075, 0.075, 1, 8);
    const mats = {};
    const mat = (nt) => mats[nt] || (mats[nt] = new THREE.MeshStandardMaterial({ color: NT[nt] ?? NT.N, roughness: 0.4, metalness: 0.1, emissive: NT[nt] ?? NT.N, emissiveIntensity: 0.18 }));

    for (let i = 0; i < n; i++) {
      const pos = from + i;
      const nt = seq[pos - 1] || 'N';
      const comp = COMP[nt] || 'N';
      const a = strandA[i], b = strandB[i];
      const mid = a.clone().add(b).multiplyScalar(0.5);
      const v = varMap.get(pos);
      [[a, mid, nt], [mid, b, comp]].forEach(([p, q, base]) => {
        const len = p.distanceTo(q);
        const m = new THREE.Mesh(rungGeo, mat(base));
        m.scale.set(1, len, 1);
        m.position.copy(p.clone().add(q).multiplyScalar(0.5));
        m.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), q.clone().sub(p).normalize());
        m.userData = { position: pos, nt, variant: v };
        g.add(m); this.pickables.push(m);
      });
      const s1 = new THREE.Mesh(sphere, mat(nt)); s1.position.copy(a); s1.userData = { position: pos, nt, variant: v };
      const s2 = new THREE.Mesh(sphere, mat(comp)); s2.position.copy(b); s2.userData = { position: pos, nt, variant: v };
      g.add(s1, s2); this.pickables.push(s1, s2);

      if (v) {
        const known = !!v.known;
        const halo = new THREE.Mesh(new THREE.SphereGeometry(0.8, 24, 18), new THREE.MeshBasicMaterial({ color: known ? 0xF43F5E : 0xFBBF24, transparent: true, opacity: 0.32, depthWrite: false }));
        halo.position.copy(mid);
        halo.userData = { position: pos, nt, variant: v, pulse: true };
        g.add(halo); this.pickables.push(halo);
        const pin = new THREE.Mesh(new THREE.ConeGeometry(0.34, 0.9, 16), new THREE.MeshStandardMaterial({ color: known ? 0xF43F5E : 0xFBBF24, emissive: known ? 0xF43F5E : 0xFBBF24, emissiveIntensity: 0.6 }));
        const outward = mid.clone(); outward.y = 0; outward.normalize();
        pin.position.copy(mid.clone().add(outward.multiplyScalar(2.6)));
        pin.lookAt(mid); pin.rotateX(Math.PI / 2);
        pin.userData = { position: pos, nt, variant: v };
        g.add(pin); this.pickables.push(pin);
      }
      if (this.selected === pos) {
        const ring = new THREE.Mesh(new THREE.TorusGeometry(2.25, 0.06, 10, 48), new THREE.MeshBasicMaterial({ color: 0x60A5FA }));
        ring.rotation.x = Math.PI / 2; ring.position.y = mid.y;
        ring.userData = { ring: true };
        g.add(ring);
      }
    }
    g.rotation.y = this.spinAngle;
    this.root.add(g);
    this.range = { from, to };
    if (this.opts.onRange) this.opts.onRange(this.range);
  }

  resetView() {
    const n = Math.min(this.opts.window, this.sequence.length || this.opts.window);
    const len = n * RISE + 4, fov = (this.camera.fov * Math.PI) / 180;
    const fit = this.opts.horizontal ? len / (2 * Math.tan(fov / 2) * Math.max(this.camera.aspect, 0.6)) : len / (2 * Math.tan(fov / 2));
    const d = Math.max(12, fit * (this.opts.compact ? 0.95 : 0.8));
    this.camera.position.set(0, 2, d);
    this.camera.lookAt(0, 0, 0);
    if (this.controls) { this.controls.target.set(0, 0, 0); this.controls.update(); }
  }

  setAutoRotate(on) { this.spin = on; }

  _pick(e) {
    const r = this.renderer.domElement.getBoundingClientRect();
    this.pointer.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
    this.raycaster.setFromCamera(this.pointer, this.camera);
    const hit = this.raycaster.intersectObjects(this.pickables, false)[0];
    return hit ? { data: hit.object.userData, x: e.clientX - r.left, y: e.clientY - r.top } : null;
  }
  _hover(e) {
    const h = this._pick(e);
    this.renderer.domElement.style.cursor = h ? 'pointer' : '';
    if (this.opts.onHover) this.opts.onHover(h);
  }
  _click(e) {
    const h = this._pick(e);
    if (h && this.opts.onSelect) this.opts.onSelect(h.data.position, h.data);
  }

  resize() {
    const w = this.container.clientWidth, h = this.container.clientHeight;
    if (!w || !h) return;
    this.camera.aspect = w / h; this.camera.updateProjectionMatrix();
    this.renderer.setSize(w, h);
  }

  _animate() {
    const tick = (t) => {
      this._raf = requestAnimationFrame(tick);
      if (this.spin && !this.reduceMotion && this.helix) { this.spinAngle += 0.006; this.helix.rotation.y = this.spinAngle; }
      if (this.helix) this.helix.children.forEach((c) => { if (c.userData.pulse) c.material.opacity = 0.22 + Math.sin(t / 300) * 0.12; });
      if (this.controls) this.controls.update();
      this.renderer.render(this.scene, this.camera);
    };
    this._raf = requestAnimationFrame(tick);
  }

  _dispose(obj) {
    obj.traverse((o) => { if (o.geometry) o.geometry.dispose(); if (o.material && !Array.isArray(o.material)) o.material.dispose(); });
  }

  destroy() {
    cancelAnimationFrame(this._raf);
    this._ro.disconnect();
    this.renderer.dispose();
    this.container.removeChild(this.renderer.domElement);
  }
}
