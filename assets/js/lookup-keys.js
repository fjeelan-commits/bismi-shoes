(function () {
  var activeIndex = 0;
  var lastKey = "";
  var opener = null;

  function openModal() {
    var modals = document.querySelectorAll(".lookup-modal");
    for (var i = 0; i < modals.length; i++) {
      if (!modals[i].hidden) {
        return modals[i];
      }
    }
    return null;
  }

  function visibleResults() {
    var modal = openModal();
    return modal ? modal.querySelector(".lookup-results") : null;
  }

  function choices(results) {
    return results ? Array.prototype.slice.call(results.querySelectorAll(".lookup-choice")) : [];
  }

  function choiceKey(items) {
    return items.map(function (item) {
      return item.textContent;
    }).join("\n");
  }

  function highlight(items, index) {
    items.forEach(function (item, itemIndex) {
      if (itemIndex === index) {
        item.classList.add("active");
        item.scrollIntoView({ block: "nearest" });
      } else {
        item.classList.remove("active");
      }
    });
    activeIndex = items.length ? index : -1;
  }

  function syncHighlight() {
    var results = visibleResults();
    var items = choices(results);
    var key = choiceKey(items);
    if (!results || items.length === 0) {
      lastKey = "";
      activeIndex = -1;
      return;
    }
    if (key !== lastKey) {
      lastKey = key;
      activeIndex = 0;
    }
    if (activeIndex < 0 || activeIndex >= items.length) {
      activeIndex = 0;
    }
    highlight(items, activeIndex);
  }

  function move(step) {
    var items = choices(visibleResults());
    if (items.length === 0) {
      return;
    }
    var next = activeIndex + step;
    if (next < 0) {
      next = 0;
    }
    if (next >= items.length) {
      next = items.length - 1;
    }
    highlight(items, next);
  }

  function chooseActive() {
    var items = choices(visibleResults());
    if (activeIndex >= 0 && items[activeIndex]) {
      items[activeIndex].click();
    }
  }

  function shouldIgnoreEnter(target) {
    if (!target || !target.closest) {
      return false;
    }
    if (target.classList && target.classList.contains("lookup-choice")) {
      return true;
    }
    if (target.id === "lookupFilter") {
      return false;
    }
    return target.tagName === "BUTTON" || target.tagName === "A" || target.tagName === "INPUT";
  }

  document.addEventListener("keydown", function (event) {
    if (event.key !== "F2" && event.key !== "F3") {
      return;
    }
    var target = event.target;
    if (target && target.closest && !target.closest(".lookup-modal")) {
      opener = target;
    }
  }, true);

  document.addEventListener("click", function (event) {
    var button = event.target && event.target.closest ? event.target.closest("#retrieveHold") : null;
    if (button) {
      opener = button;
    }
  }, true);

  document.addEventListener("keydown", function (event) {
    if (event.key !== "Escape") {
      return;
    }
    var modal = openModal();
    if (!modal || modal.id === "itemPictureModal") {
      return;
    }
    var field = opener;
    setTimeout(function () {
      if (field && document.contains(field) && typeof field.focus === "function") {
        field.focus();
      }
    }, 0);
  }, true);

  document.addEventListener("keydown", function (event) {
    if (!openModal()) {
      return;
    }
    if (event.key !== "ArrowDown" && event.key !== "ArrowUp" && event.key !== "Enter") {
      return;
    }
    if (event.key === "Enter" && shouldIgnoreEnter(event.target)) {
      return;
    }
    event.preventDefault();
    syncHighlight();
    if (event.key === "ArrowDown") {
      move(1);
    } else if (event.key === "ArrowUp") {
      move(-1);
    } else {
      chooseActive();
    }
  });

  var observer = new MutationObserver(function () {
    syncHighlight();
  });
  observer.observe(document.documentElement, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ["hidden"]
  });
})();
