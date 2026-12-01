import { createContext, useContext } from "react";

export const WorkspaceToolsContext = createContext(null);
export const useWorkspaceTools = () => useContext(WorkspaceToolsContext);
