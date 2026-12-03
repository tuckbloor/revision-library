import re
import subprocess
import sys
import tempfile
import time
import uuid
from pathlib import Path
from urllib.parse import urlsplit

import uno
import unohelper
from com.sun.star.awt.MessageBoxType import ERRORBOX
from com.sun.star.frame import FeatureStateEvent, XDispatch, XDispatchProviderInterceptor


def property_value(name, value):
    return uno.createUnoStruct("com.sun.star.beans.PropertyValue", name, 0, value, 0)


SAVE_FORMATS = {
    ".odt": "writer8",
    ".ods": "calc8",
    ".docx": "Office Open XML Text",
    ".xlsx": "Calc MS Excel 2007 XML",
    ".pdf": "draw_pdf_Export",
}


class RemoteSave(unohelper.Base, XDispatch):
    def __init__(self, document, address):
        self.document = document
        self.address = address
        self.filter = SAVE_FORMATS[Path(urlsplit(address).path).suffix.lower()]

    def dispatch(self, _url, _arguments):
        if not self.document.isModified() or self.document.isReadonly():
            return
        try:
            self.document.storeToURL(self.address, (
                property_value("FilterName", self.filter),
                property_value("Overwrite", True),
            ))
            self.document.setModified(False)
        except Exception:
            window = self.document.getCurrentController().getFrame().getContainerWindow()
            dialog = window.getToolkit().createMessageBox(
                window, ERRORBOX, 1, "Document Server",
                "The file could not be saved to the library. Your changes are still open. Check the connection or whether a newer revision was saved before trying again.",
            )
            dialog.execute()

    def addStatusListener(self, listener, url):
        event = FeatureStateEvent()
        event.Source = self
        event.FeatureURL = url
        event.IsEnabled = not self.document.isReadonly()
        listener.statusChanged(event)

    def removeStatusListener(self, _listener, _url):
        pass


class SaveInterceptor(unohelper.Base, XDispatchProviderInterceptor):
    def __init__(self, save):
        self.save = save
        self.master = None
        self.slave = None

    def queryDispatch(self, url, target, flags):
        if url.Complete == ".uno:Save":
            return self.save
        return self.slave.queryDispatch(url, target, flags) if self.slave else None

    def queryDispatches(self, requests):
        return tuple(self.queryDispatch(item.FeatureURL, item.FrameName, item.SearchFlags) for item in requests)

    def getMasterDispatchProvider(self):
        return self.master

    def getSlaveDispatchProvider(self):
        return self.slave

    def setMasterDispatchProvider(self, provider):
        self.master = provider

    def setSlaveDispatchProvider(self, provider):
        self.slave = provider


def connect(pipe):
    context = uno.getComponentContext()
    resolver = context.ServiceManager.createInstanceWithContext("com.sun.star.bridge.UnoUrlResolver", context)
    for _attempt in range(60):
        try:
            return resolver.resolve(f"uno:pipe,name={pipe};urp;StarOffice.ComponentContext")
        except Exception:
            time.sleep(0.2)
    raise RuntimeError("LibreOffice did not start")


def open_document(program, address, origin="http://127.0.0.1:8013"):
    if not re.fullmatch(re.escape(origin) + r"/dav/edit/[a-f0-9]{64}/[A-Za-z0-9._%~-]+\.(?:odt|ods|docx|xlsx|pdf)", address, re.IGNORECASE):
        raise ValueError("Invalid Document Server file address.")
    pipe = "document-server-" + uuid.uuid4().hex
    with tempfile.TemporaryDirectory(prefix="document-server-office-") as profile:
        process = subprocess.Popen([
            program, "-env:UserInstallation=" + Path(profile).as_uri(),
            "--nodefault", "--nologo", "--nofirststartwizard", "--norestore",
            f"--accept=pipe,name={pipe};urp;StarOffice.ComponentContext",
        ], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        desktop = None
        try:
            context = connect(pipe)
            desktop = context.ServiceManager.createInstanceWithContext("com.sun.star.frame.Desktop", context)
            options = (property_value("FilterName", "draw_pdf_import"),) if urlsplit(address).path.lower().endswith(".pdf") else ()
            document = desktop.loadComponentFromURL(address, "_blank", 0, options)
            if not document:
                raise RuntimeError("Could not open the document.")
            frame = document.getCurrentController().getFrame()
            interceptor = SaveInterceptor(RemoteSave(document, address))
            frame.registerDispatchProviderInterceptor(interceptor)
            while process.poll() is None:
                try:
                    if document.getCurrentController() is None:
                        break
                except Exception:
                    break
                time.sleep(0.5)
        finally:
            if desktop is not None:
                try:
                    desktop.terminate()
                except Exception:
                    pass
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.terminate()
                process.wait(timeout=5)


if __name__ == "__main__":
    open_document(sys.argv[1], sys.argv[2], sys.argv[3] if len(sys.argv) > 3 else "http://127.0.0.1:8013")

