import { TabulatorFull } from "tabulator-tables";

export default class WorkspaceTable extends TabulatorFull {
  #mount;

  constructor(host, options) {
    // Tabulator's interaction listeners are attached to its root element.
    // Give each instance a root that can be discarded after a React remount.
    const mount = host.ownerDocument.createElement("div");
    super(mount, options);
    this.#mount = mount;
    host.append(mount);
  }

  destroy() {
    try {
      super.destroy();
    } finally {
      this.#mount.remove();
    }
  }
}
