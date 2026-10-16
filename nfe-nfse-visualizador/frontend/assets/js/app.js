// Local: http://localhost:8080 | Producao: https://api3.auctusconsultoria.com.br
const API_BASE_URL =
  window.NF_API_BASE_URL || "https://api3.auctusconsultoria.com.br";

document.addEventListener("DOMContentLoaded", () => {
  const xmlInput = document.getElementById("xmlInput");
  const btnPickXml = document.getElementById("btnPickXml");
  const xmlFileName = document.getElementById("xmlFileName");
  const btnVisualizar = document.getElementById("btnVisualizar");
  const statusEl = document.getElementById("status");
  const detectedTypeEl = document.getElementById("detectedType");
  const viewerLabel = document.getElementById("viewerLabel");
  const pdfFrame = document.getElementById("pdfFrame");

  let objectUrl = null;

  if (!xmlInput || !btnVisualizar || !statusEl || !pdfFrame) {
    console.error("Frontend incompleto: verifique se index.html e assets/js/app.js sao da mesma versao.");
    return;
  }

  if (btnPickXml) {
    btnPickXml.addEventListener("click", () => xmlInput.click());
  }

  xmlInput.addEventListener("change", async () => {
    const file = xmlInput.files && xmlInput.files.length > 0 ? xmlInput.files[0] : null;
    if (xmlFileName) {
      xmlFileName.textContent = file ? file.name : "Nenhum arquivo selecionado";
    }

    if (!file) {
      hideDetected();
      setStatus("Nenhum arquivo selecionado.", false);
      return;
    }

    try {
      const text = await file.text();
      const info = detectDocumentType(text);
      showDetected(info);
      setStatus(`Arquivo selecionado: ${file.name}. Clique em Visualizar documento.`, false);
    } catch (error) {
      hideDetected();
      setStatus(error instanceof Error ? error.message : "XML invalido.", true);
    }
  });

  btnVisualizar.addEventListener("click", () => visualizar());

  setStatus("Pronto para carregar XML (NF-e, NFS-e ou CT-e).", false);

  async function visualizar() {
    const file = xmlInput.files && xmlInput.files.length > 0 ? xmlInput.files[0] : null;
    if (!file) {
      setStatus("Selecione um XML antes de visualizar.", true);
      xmlInput.click();
      return;
    }

    const form = new FormData();
    form.append("xml", file);

    toggleLoading(true);
    setStatus("Identificando documento e gerando PDF...", false);

    try {
      const response = await fetch(`${API_BASE_URL}/v1/visualizar`, {
        method: "POST",
        body: form
      });

      if (!response.ok) {
        const message = await response.text();
        throw new Error(message || `Falha HTTP ${response.status}`);
      }

      const label =
        response.headers.get("X-Document-Label") ||
        response.headers.get("x-document-label") ||
        "Documento";
      const type =
        response.headers.get("X-Document-Type") ||
        response.headers.get("x-document-type") ||
        "";

      const blob = await response.blob();
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
      }
      objectUrl = URL.createObjectURL(blob);
      pdfFrame.src = objectUrl;

      showDetected({ type, label, description: labelFromType(type, label) });
      if (viewerLabel) {
        viewerLabel.hidden = false;
        viewerLabel.textContent = label;
      }
      setStatus(`${label} gerado com sucesso.`, false);
    } catch (error) {
      const errorMessage = error instanceof Error ? error.message : "Erro ao processar XML.";
      setStatus(errorMessage, true);
    } finally {
      toggleLoading(false);
    }
  }

  function detectDocumentType(xmlText) {
    const parser = new DOMParser();
    const xmlDoc = parser.parseFromString(xmlText, "application/xml");
    if (xmlDoc.querySelector("parsererror")) {
      throw new Error("XML invalido ou mal formatado.");
    }

    const has = (name) => !!firstByLocalName(xmlDoc, name);
    const mod = textByPath(xmlDoc, ["ide", "mod"]);

    if (has("infCte") || has("CTe") || has("cteProc") || has("cteOSProc") || has("CTeOS")) {
      if (mod === "67" || has("cteOSProc") || has("CTeOS")) {
        return {
          type: "cte_os",
          label: "DACTE-OS",
          description: "CT-e OS (modelo 67) → DACTE-OS"
        };
      }
      return {
        type: "cte",
        label: "DACTE",
        description: "CT-e (modelo 57) → DACTE"
      };
    }

    if (has("infNFe") || has("NFe") || has("nfeProc")) {
      return {
        type: "nfe",
        label: "DANFE",
        description: "NF-e → DANFE"
      };
    }

    if (has("InfNfse") || has("infNFSe") || has("CompNfse") || has("NFSe") || has("Nfse")) {
      return {
        type: "nfse",
        label: "DANFS-e",
        description: "NFS-e → DANFS-e"
      };
    }

    throw new Error("Tipo de XML nao reconhecido. Envie NF-e, NFS-e ou CT-e.");
  }

  function labelFromType(type, fallback) {
    const map = {
      nfe: "NF-e → DANFE",
      nfse: "NFS-e → DANFS-e",
      cte: "CT-e → DACTE",
      cte_os: "CT-e OS → DACTE-OS"
    };
    return map[type] || fallback || "Documento fiscal";
  }

  function showDetected(info) {
    if (!detectedTypeEl || !info) return;
    detectedTypeEl.hidden = false;
    detectedTypeEl.textContent = `Identificado: ${info.description || info.label}`;
  }

  function hideDetected() {
    if (detectedTypeEl) {
      detectedTypeEl.hidden = true;
      detectedTypeEl.textContent = "";
    }
    if (viewerLabel) {
      viewerLabel.hidden = true;
      viewerLabel.textContent = "";
    }
  }

  function toggleLoading(loading) {
    btnVisualizar.disabled = loading;
    if (btnPickXml) {
      btnPickXml.disabled = loading;
    }
  }

  function setStatus(message, isError) {
    statusEl.textContent = message;
    statusEl.classList.remove("error", "success");
    statusEl.classList.add(isError ? "error" : "success");
  }

  function firstByLocalName(root, name) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT);
    let current = walker.currentNode;
    while (current) {
      if ((current.localName || current.nodeName) === name) return current;
      current = walker.nextNode();
    }
    return null;
  }

  function textByPath(root, path) {
    let current = root;
    for (const step of path) {
      if (!current) return "";
      let next = null;
      if (current.nodeType === Node.DOCUMENT_NODE) {
        next = firstByLocalName(current, step);
      } else {
        for (const child of current.children || []) {
          if ((child.localName || child.nodeName) === step) {
            next = child;
            break;
          }
        }
      }
      current = next;
    }
    return current ? (current.textContent || "").trim() : "";
  }
});
