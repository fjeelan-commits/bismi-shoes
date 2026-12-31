(function () {
  var modal = null;
  var current = null;
  var opener = null;

  function el(tag, className, text) {
    var node = document.createElement(tag);
    node.className = className || "";
    if (text) {
      node.textContent = text;
    }
    return node;
  }

  function button(className, text, onClick) {
    var node = el("button", className, text);
    node.type = "button";
    node.addEventListener("click", onClick);
    return node;
  }

  function build() {
    modal = el("div", "lookup-modal");
    modal.id = "itemPictureModal";
    modal.hidden = true;
    modal.setAttribute("role", "dialog");
    modal.setAttribute("aria-modal", "true");
    var panel = el("div", "lookup-panel item-picture-panel");
    var head = el("div", "d-flex justify-content-between align-items-center mb-3");
    modal._title = el("h5", "mb-0");
    modal._close = button("btn-close", "", close);
    modal._close.setAttribute("aria-label", "Close");
    head.appendChild(modal._title);
    head.appendChild(modal._close);
    modal._image = el("img", "item-picture-large");
    modal._image.alt = "Item picture";
    modal._actions = el("div", "d-flex justify-content-end gap-2 mt-3");
    modal._actions.appendChild(button("btn btn-sm btn-primary", "Replace", function () { act("onReplace"); }));
    modal._actions.appendChild(button("btn btn-sm btn-outline-danger", "Remove", function () { act("onRemove"); }));
    panel.appendChild(head);
    panel.appendChild(modal._image);
    panel.appendChild(modal._actions);
    modal.appendChild(panel);
    modal.addEventListener("click", function (event) {
      if (event.target === modal) {
        close();
      }
    });
    document.body.appendChild(modal);
  }

  function open(src, options) {
    if (!modal) {
      build();
    }
    current = options || {};
    opener = document.activeElement;
    modal._title.textContent = current.title || "Item picture";
    modal._image.src = src;
    modal._actions.hidden = !current.onReplace;
    modal.hidden = false;
    modal._close.focus();
  }

  function close() {
    modal.hidden = true;
    current = null;
    if (opener && document.contains(opener)) {
      opener.focus();
    }
    opener = null;
  }

  function act(name) {
    var handler = current && current[name];
    close();
    if (handler) {
      handler();
    }
  }

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && modal && !modal.hidden) {
      event.preventDefault();
      close();
    }
  });

  // Read-only thumbnails rendered by the server or the sales grid.
  document.addEventListener("click", function (event) {
    var trigger = event.target.closest(".item-picture-view");
    if (trigger) {
      open(trigger.querySelector("img").src);
    }
  });

  window.ItemPicture = {
    open: open,
    thumb: function (src) {
      var wrap;
      if (src) {
        wrap = el("button", "item-picture-view");
        wrap.type = "button";
        wrap.tabIndex = -1;
        wrap.title = "View picture";
        wrap.setAttribute("aria-label", "View picture");
        var img = el("img", "item-thumb");
        img.alt = "Item picture";
        img.src = src;
        wrap.appendChild(img);
        return wrap;
      }
      wrap = el("span", "item-thumb-empty", "\u2013");
      wrap.title = "No picture";
      return wrap;
    }
  };
})();
